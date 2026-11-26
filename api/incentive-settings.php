<?php
/** Fuel Station ERP | Settings > Incentive Settings | gun-wise incentive configuration.
 * Stores only branch-specific settings in app_settings; gun counts and eligibility are live.
 */
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';

const IS_SETTING_KEY = 'bunk_gun_incentives_v1';

function is_fail(string $message, int $status = 422): never
{
    throw new RuntimeException($message, $status);
}

/** A branch login is necessary; never accept branch_id from request data. */
function is_scope(PDO $db, array $user, bool $lock = false): array
{
    if ((int)($user['role_type'] ?? 0) === 2) is_fail('Use an active business branch login to configure gun incentives.',403);
    $branchId = (int)($user['branch_id'] ?? 0);
    if ($branchId < 1) is_fail('No active branch assigned to this login.',403);
    $sql = 'SELECT b.id,b.company_id FROM branches b JOIN companies c ON c.id=b.company_id
            WHERE b.id=? AND b.status=1 AND c.status=1 LIMIT 1' . ($lock ? ' FOR UPDATE' : '');
    $stmt = $db->prepare($sql);
    $stmt->execute([$branchId]);
    $branch = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$branch) is_fail('The branch or company is inactive.',403);
    return [(int)$branch['id'], (int)$branch['company_id']];
}

function is_guns(PDO $db, int $branchId, int $companyId): array
{
    // Only real active guns in the active branch and company; no synthetic counts.
    $query = $db->prepare('SELECT g.id,g.gun_code,g.fuel_type_id,f.name AS fuel_name
        FROM fuel_guns g
        INNER JOIN fuel_types f ON f.id=g.fuel_type_id AND f.company_id=?
        WHERE g.branch_id=? AND g.status=1 AND f.status=1
        ORDER BY f.name,g.id');
    $query->execute([$companyId,$branchId]);
    $guns=$query->fetchAll(PDO::FETCH_ASSOC);

    // Reuse branch-specific fuel labels configured in the existing Fuel Types master.
    $meta = $db->prepare("SELECT setting_value FROM app_settings
        WHERE branch_id=? AND setting_key='bunk_fuel_metadata_v1' LIMIT 1");
    $meta->execute([$branchId]);
    $raw = $meta->fetchColumn();
    $labels = is_string($raw) ? json_decode($raw,true) : null;
    if (!is_array($labels)) $labels=[];

    $out=[];
    foreach ($guns as $g) {
        $id=(int)$g['id']; $fuelId=(int)$g['fuel_type_id'];
        $info=$labels[(string)$fuelId] ?? null;
        $customName=is_array($info) ? trim((string)($info['display_name']??'')) : '';
        $out[]=[
            'id'=>$id, 'name'=>(string)$g['gun_code'], 'fuel_type_id'=>$fuelId,
            'fuel_name'=>$customName!=='' ? $customName : (string)$g['fuel_name']
        ];
    }
    return $out;
}

function is_current(PDO $db, int $branchId): array
{
    $stmt=$db->prepare('SELECT setting_value,updated_at FROM app_settings
                         WHERE branch_id=? AND setting_key=? LIMIT 1');
    $stmt->execute([$branchId, IS_SETTING_KEY]);
    $row=$stmt->fetch(PDO::FETCH_ASSOC);
    $decoded=$row && is_string($row['setting_value']) ? json_decode($row['setting_value'],true) : null;
    if (!is_array($decoded)) $decoded=[];
    return [
        'version'=>1,
        'enabled'=>($decoded['enabled']??false) === true,
        'guns'=>is_array($decoded['guns']??null) ? $decoded['guns'] : [],
        'updated_at'=>$row ? (string)$row['updated_at'] : null
    ];
}

/** Validate decimals as strings, without floating-point rounding. */
function is_decimal(mixed $value, int $integerDigits, int $fractionDigits, string $label): string
{
    if (!is_string($value) && !is_int($value)) is_fail($label.' must be a valid non-negative number.');
    $text=trim((string)$value);
    if ($text==='') $text='0';
    // Disallow exponents, negatives, excess precision and nonnumeric strings.
    if (!preg_match('/^(?:0|[1-9][0-9]{0,'.($integerDigits-1).'})(?:\.[0-9]{1,'.$fractionDigits.'})?$/D', $text)) {
        is_fail($label.' accepts up to '.$integerDigits.' digits and '.$fractionDigits.' decimal places.');
    }
    $parts=explode('.',$text,2);
    return $parts[0].'.'.str_pad($parts[1]??'', $fractionDigits, '0');
}

/** Do not expose other branches and never trust client-supplied names or calculated totals. */
$method=request_method();
if ($method==='GET') {
    $access=require_permission('incentive-settings.php',ACTION_VIEW);
    $db=db(); [$branch,$company]=is_scope($db,$access['user']);
    $config=is_current($db,$branch);
    $guns=is_guns($db,$branch,$company);
    foreach ($guns as &$gun) {
        $saved=$config['guns'][(string)$gun['id']] ?? [];
        if (!is_array($saved)) $saved=[];
        $gun['rate_per_litre']=(string)($saved['rate_per_litre']??'0.0000');
        $gun['min_sales_litres']=(string)($saved['min_sales_litres']??'0.000');
    }
    unset($gun);
    json_success('Gun incentive settings loaded.',[
        'guns'=>$guns, 'enabled'=>$config['enabled'],
        'updated_at'=>$config['updated_at'],
        'allowed_actions'=>array_values(array_map('intval',$access['actions']))
    ]);
}
if ($method!=='POST') json_error('Method not allowed.',405);
$access=require_permission('incentive-settings.php',ACTION_UPDATE);
$data=request_data();
if (($data['operation']??'')!=='save') json_error('Unknown incentive operation.',422);
if (!is_bool($data['enabled']??null)) json_error('Incentive Status must be ON or OFF.',422);
if (!isset($data['guns'])||!is_array($data['guns'])||count($data['guns'])>500) {
    json_error('Invalid incentive rows (maximum 500).',422);
}

$db=db();
try {
    $db->beginTransaction();
    // Serializes writes for this branch and checks gun membership in the same transaction.
    [$branch,$company]=is_scope($db,$access['user'],true);
    $activeGuns=is_guns($db,$branch,$company);
    if (count($activeGuns)!==count($data['guns'])) is_fail('Gun list has changed. Refresh and try again.',409);
    if ($data['enabled'] && !$activeGuns) is_fail('Add active guns before enabling incentives.',409);
    $allowed=[];
    foreach ($activeGuns as $gun) $allowed[(string)$gun['id']]=true;
    $config=is_current($db,$branch);
    $old=['enabled'=>$config['enabled'],'guns'=>$config['guns']];
    $newRows=$config['guns']; // Preserve disabled gun settings for possible reactivation.
    $seen=[];
    foreach ($data['guns'] as $row) {
        if (!is_array($row)) is_fail('Invalid gun row.');
        $id=filter_var($row['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if ($id===false || !isset($allowed[(string)$id]) || isset($seen[(string)$id])) {
            is_fail('A gun is missing, duplicated, inactive, or from another branch.',409);
        }
        $seen[(string)$id]=true;
        $rate=is_decimal($row['rate_per_litre']??'',4,4,'Incentive per litre');
        $target=is_decimal($row['min_sales_litres']??'',8,3,'Minimum sales target');
        $newRows[(string)$id]=['rate_per_litre'=>$rate,'min_sales_litres'=>$target];
    }
    $new=['version'=>1,'enabled'=>$data['enabled'],'guns'=>$newRows];
    $stmt=$db->prepare('INSERT INTO app_settings
          (branch_id,setting_key,setting_value,description,updated_by)
          VALUES(?,?,?,?,?)
          ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),
             description=VALUES(description),updated_by=VALUES(updated_by),updated_at=NOW()');
    $stmt->execute([
        $branch,IS_SETTING_KEY,json_encode($new,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
        'Gun incentive scale: amount per litre, minimum litres, and branch-wide enable status.',
        (int)$access['user']['id']
    ]);
    audit_log((int)$access['user']['id'],ACTION_UPDATE,[
       'company_id'=>$company,'branch_id'=>$branch,'menu_id'=>(int)$access['menu']['id'],
       'old_data'=>$old,'new_data'=>$new
    ]);
    $db->commit();
    json_success('Gun incentive scale updated successfully.',['enabled'=>$new['enabled']]);
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    if ($e instanceof RuntimeException && $e->getCode()>=400 && $e->getCode()<500) {
        json_error($e->getMessage(),(int)$e->getCode());
    }
    error_log('Incentive Settings save failed: '.$e->getMessage());
    json_error('Unable to save incentive settings. Check the server error log.',500);
}
