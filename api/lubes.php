<?php
/** Fuel Station ERP Lubes Inventory – authenticated, branch-isolated CRUD & stock transactions. */
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';

function lu_scope(array $user): int {
    if ((int)($user['role_type']??0)===2) json_error('Lubes operations are only available to a business login.',403);
    $branch=(int)($user['branch_id']??0);
    if($branch<1)json_error('Your login has no assigned branch.',403);
    $s=db()->prepare('SELECT b.id FROM branches b JOIN companies c ON c.id=b.company_id WHERE b.id=:b AND b.status=1 AND c.status=1 LIMIT 1');
    $s->execute([':b'=>$branch]);if(!$s->fetchColumn())json_error('Your branch is inactive.',403);
    return $branch;
}
function lu_company(PDO $db,int $branch):int {
    $s=$db->prepare('SELECT company_id FROM branches WHERE id=:b LIMIT 1');
    $s->execute([':b'=>$branch]);
    $company=(int)$s->fetchColumn();
    if($company<1)json_error('No valid company is assigned to your branch.',403);
    return $company;
}
function lu_ref(int $id):string{return encryptReference('lube-product',$id);}
function lu_id($ref):int {try{return decryptReference((string)$ref,'lube-product');}catch(Throwable $e){json_error('Invalid lube product reference.',422);}}
function lu_product(PDO $db,int $branch,int $id,bool $lock=false):array {
    // Products belong to the company; Godown/Table stock remains branch-specific.
    $s=$db->prepare('SELECT p.*, p.sku AS product_code, p.selling_price AS mrp,
               p.tax_rate AS gst_rate
          FROM lube_products p INNER JOIN branches b ON b.company_id=p.company_id
          WHERE p.id=:id AND b.id=:b LIMIT 1'.($lock?' FOR UPDATE':''));
    $s->execute([':id'=>$id,':b'=>$branch]);$r=$s->fetch(PDO::FETCH_ASSOC);
    if(!$r)json_error('Lube product was not found in your business.',404);
    $cost=$db->prepare('SELECT average_cost FROM lube_location_stock
                        WHERE branch_id=:b AND product_id=:p AND location_type=1 LIMIT 1');
    $cost->execute([':b'=>$branch,':p'=>$id]);
    $r['average_cost']=(float)($cost->fetchColumn()?:0);
    return $r;
}
function lu_day($value):string { $v=trim((string)$value);$d=DateTimeImmutable::createFromFormat('!Y-m-d',$v);if(!$d||$d->format('Y-m-d')!==$v)json_error('Select a valid date.',422);return $v; }
function lu_decimal($v,string $label,float $max=999999999.99,int $places=2):float {
    $v=trim((string)$v);if(!preg_match('/^(?:0|[1-9][0-9]{0,12})(?:\.[0-9]{1,4})?$/',$v))json_error('Invalid '.$label.'.',422);
    $n=(float)$v;if(!is_finite($n)||$n>$max||round($n,$places)!==$n)json_error('Invalid '.$label.'.',422);
    return $n;
}
function lu_clean_product(array $data):array {
    $name=preg_replace('/\s+/u',' ',trim((string)($data['name']??'')));
    if($name===''||mb_strlen($name)>150)json_error('Enter a product name (up to 150 characters).',422);
    if(preg_match('/^[=+@]/u',$name))json_error('Product name cannot begin with a spreadsheet formula operator.',422);
    $code=strtoupper(trim((string)($data['product_code']??'')));
    if($code!==''&&!preg_match('/^[A-Z0-9._-]{2,60}$/',$code))json_error('Product code must be 2–60 letters, digits, . _ or -.',422);
    $hsn=trim((string)($data['hsn_code']??''));if($hsn!==''&&!preg_match('/^[0-9]{2,12}$/',$hsn))json_error('HSN must contain 2–12 digits.',422);
    $unit=trim((string)($data['unit']??'Pieces'));if($unit===''||mb_strlen($unit)>20)json_error('Enter a valid unit.',422);
    $type=(int)($data['product_type']??1);if(!in_array($type,[1,2],true))json_error('Invalid product type.',422);
    $gst=lu_decimal($data['gst_rate']??'18','GST rate',100,2);
    $mrp=lu_decimal($data['mrp']??'0','selling price',999999999,2);
    $box=filter_var($data['pieces_per_box']??1,FILTER_VALIDATE_INT);
    if($box===false||$box<1||$box>100000)json_error('Pieces per box must be between 1 and 100,000.',422);
    return compact('name','code','hsn','unit','type','gst','mrp','box');
}
function lu_save_photo():?string {
    if(!isset($_FILES['photo'])||($_FILES['photo']['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE)return null;
    $file=$_FILES['photo'];if(($file['error']??-1)!==UPLOAD_ERR_OK)json_error('Image upload failed.',422);
    if(($file['size']??0)>2*1024*1024)json_error('Image must be 2 MB or smaller.',422);
    $mime=(new finfo(FILEINFO_MIME_TYPE))->file((string)$file['tmp_name']);
    $types=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
    if(!isset($types[$mime])||!getimagesize((string)$file['tmp_name']))json_error('Upload JPG, PNG or WebP images only.',422);
    $dir=dirname(__DIR__).'/uploads/lubes';if(!is_dir($dir)&&!mkdir($dir,0750,true)&&!is_dir($dir))json_error('Upload directory unavailable.',500);
    $name=bin2hex(random_bytes(16)).'.'.$types[$mime];
    if(!move_uploaded_file($file['tmp_name'],$dir.'/'.$name))json_error('Could not save product image.',500);
    return 'uploads/lubes/'.$name;
}
function lu_stock_locked(PDO $db,int $branch,int $id,int $loc):float {
    $stmt=$db->prepare('INSERT IGNORE INTO lube_location_stock(branch_id,product_id,location_type,quantity) VALUES(:b,:p,:l,0)');
    $stmt->execute([':b'=>$branch,':p'=>$id,':l'=>$loc]);
    $stmt=$db->prepare('SELECT quantity FROM lube_location_stock WHERE branch_id=:b AND product_id=:p AND location_type=:l FOR UPDATE');
    $stmt->execute([':b'=>$branch,':p'=>$id,':l'=>$loc]);return (float)$stmt->fetchColumn();
}
function lu_move(PDO $db,int $branch,int $id,int $loc,float $delta,int $kind,string $reference,?string $notes,int $user,float $cost,?string $day=null):void {
    $before=lu_stock_locked($db,$branch,$id,$loc);$after=round($before+$delta,3);
    if($after<0)json_error('Insufficient '.($loc===1?'Godown':'Table').' stock. Available: '.$before.' pieces.',422);
    $s=$db->prepare('UPDATE lube_location_stock SET quantity=:q WHERE branch_id=:b AND product_id=:p AND location_type=:l');
    $s->execute([':q'=>$after,':b'=>$branch,':p'=>$id,':l'=>$loc]);
    $s=$db->prepare('INSERT INTO lube_stock_movements(branch_id,product_id,location_type,movement_date,movement_type,reference_no,quantity_delta,quantity_after,unit_cost,notes,created_by) VALUES(:b,:p,:l,:day,:t,:r,:d,:q,:cost,:notes,:user)');
    $s->execute([':b'=>$branch,':p'=>$id,':l'=>$loc,':day'=>$day?:date('Y-m-d'),':t'=>$kind,':r'=>$reference,':d'=>$delta,':q'=>$after,':cost'=>$cost,':notes'=>$notes,':user'=>$user]);
}
function lu_product_json(array $p):array {
    return ['ref'=>lu_ref((int)$p['id']),'code'=>$p['product_code'],'name'=>$p['name'],
      'product_type'=>(int)$p['product_type'],'unit'=>$p['unit'],'hsn_code'=>$p['hsn_code'],
      'gst_rate'=>(float)$p['gst_rate'],'mrp'=>(float)$p['mrp'],'average_cost'=>(float)$p['average_cost'],
      'pieces_per_box'=>(int)$p['pieces_per_box'],'photo'=>$p['image_path'],'status'=>(int)$p['status'],
      'display_order'=>(int)$p['display_order'],'godown'=>(float)($p['godown']??0),
      'table_stock'=>(float)($p['table_stock']??0),
      'total'=>(float)($p['godown']??0)+(float)($p['table_stock']??0)];
}
function lu_products(PDO $db,int $branch):array {
    $s=$db->prepare('SELECT p.*, p.sku AS product_code, p.selling_price AS mrp,
      p.tax_rate AS gst_rate, COALESCE(g.average_cost,0) AS average_cost,
      COALESCE(g.quantity,0) AS godown, COALESCE(t.quantity,0) AS table_stock
      FROM lube_products p JOIN branches b ON b.company_id=p.company_id AND b.id=:b
      LEFT JOIN lube_location_stock g ON g.branch_id=b.id AND g.product_id=p.id AND g.location_type=1
      LEFT JOIN lube_location_stock t ON t.branch_id=b.id AND t.product_id=p.id AND t.location_type=2
      ORDER BY p.display_order,p.id');
    $s->execute([':b'=>$branch]);return array_map('lu_product_json',$s->fetchAll(PDO::FETCH_ASSOC));
}
function lu_excel_rows(string $filename):array {
    $ext=strtolower(pathinfo($filename,PATHINFO_EXTENSION));$rows=[];
    if($ext==='csv') {
        $fh=fopen((string)$_FILES['sheet']['tmp_name'],'rb');if(!$fh)json_error('Could not read CSV file.',422);
        while(($row=fgetcsv($fh,0,',','"','\\'))!==false){$rows[]=$row;if(count($rows)>1502)break;}fclose($fh);
    }elseif($ext==='xlsx'){
        if(!class_exists('ZipArchive')||!function_exists('simplexml_load_string'))json_error('Enable PHP zip and SimpleXML extensions to import XLSX.',422);
        $z=new ZipArchive();if($z->open((string)$_FILES['sheet']['tmp_name'])!==true)json_error('Invalid XLSX file.',422);
        $strings=[];$raw=$z->getFromName('xl/sharedStrings.xml');if($raw!==false && strlen($raw)>6*1024*1024){$z->close();json_error('XLSX shared strings are too large.',422);}
        if($raw!==false){$xml=@simplexml_load_string($raw);if(!$xml){$z->close();json_error('Cannot read XLSX strings.',422);}foreach($xml->si as $si){$value=(string)$si->t;if($value===''){foreach($si->r as $run){$value.=(string)$run->t;}}$strings[]=trim($value);}}
        $raw=$z->getFromName('xl/worksheets/sheet1.xml');$z->close();if($raw!==false&&strlen($raw)>6*1024*1024)json_error('XLSX sheet is too large.',422);if($raw===false)json_error('Only first-sheet XLSX files are supported.',422);
        $sheet=@simplexml_load_string($raw);if(!$sheet)json_error('Invalid first worksheet.',422);
        $xmlRows=$sheet->sheetData->row??[];
        foreach($xmlRows as $xmlRow){$line=[];foreach($xmlRow->c as $cell){$address=(string)$cell['r'];preg_match('/^[A-Z]+/',$address,$m);$letters=$m[0]??'A';$index=0;foreach(str_split($letters) as $ch)$index=$index*26+ord($ch)-64;$index--;
            if($index<0||$index>40)continue;$type=(string)$cell['t'];$value=(string)$cell->v;
            if($type==='s')$value=$strings[(int)$value]??'';if($type==='inlineStr')$value=(string)$cell->is->t;$line[$index]=$value;
        }if($line){$rows[]=array_replace(array_fill(0,max(array_keys($line))+1,''),$line);}if(count($rows)>1502)break;}
    }else json_error('Upload .xlsx or .csv only.',422);
    if(count($rows)<2)json_error('The spreadsheet has no product rows.',422);
    return $rows;
}

$method=request_method();
if($method==='GET'){
    $access=require_permission('lubes-inventory.php',ACTION_VIEW);$branch=lu_scope($access['user']);
    $view=(string)($_GET['view']??'list');$common=['allowed_actions'=>$access['actions']];
    if($view==='list'){
        $rows=lu_products(db(),$branch);$s=['products'=>count($rows),'active'=>0,'godown'=>0,'table_stock'=>0,'stock_value'=>0];
        foreach($rows as $r){if($r['status'])$s['active']++;$s['godown']+=$r['godown'];$s['table_stock']+=$r['table_stock'];$s['stock_value']+=($r['total']*$r['average_cost']);}
        json_success('Lubes loaded.',$common+['products'=>$rows,'summary'=>$s]);
    }
    if($view==='product'||$view==='ledger'){
        $id=lu_id($_GET['ref']??'');$p=lu_product(db(),$branch,$id);
        $s=db()->prepare('SELECT COALESCE(SUM(CASE WHEN location_type=1 THEN quantity ELSE 0 END),0) godown,COALESCE(SUM(CASE WHEN location_type=2 THEN quantity ELSE 0 END),0) table_stock FROM lube_location_stock WHERE branch_id=:b AND product_id=:p');
        $s->execute([':b'=>$branch,':p'=>$id]);$stock=$s->fetch(PDO::FETCH_ASSOC);$p=array_merge($p,$stock);
        $response=['product'=>lu_product_json($p)];
        if($view==='ledger'){
            $s=db()->prepare('SELECT movement_date,movement_type,location_type,reference_no,quantity_delta,quantity_after,unit_cost,notes,created_at FROM lube_stock_movements WHERE branch_id=:b AND product_id=:p ORDER BY movement_date DESC,id DESC LIMIT 1500');
            $s->execute([':b'=>$branch,':p'=>$id]);$response['ledger']=$s->fetchAll(PDO::FETCH_ASSOC);
        }
        json_success('Lube details loaded.',$common+$response);
    }
    json_error('Unknown inventory view.',422);
}
if($method!=='POST')json_error('Method not allowed.',405);
$data=request_data();$op=(string)($data['operation']??'');
$action=in_array($op,['add','bulk_add','import','purchase'],true)?ACTION_CREATE:ACTION_UPDATE;
if($op==='status')$action=ACTION_UPDATE;
// A purchase must use Purchase Create permission, never Inventory Create.
$access=require_permission($op==='purchase'?'lubes-purchase.php':'lubes-inventory.php',$action);$user=$access['user'];$branch=lu_scope($user);$actor=(int)$user['id'];$db=db();$company=lu_company($db,$branch);
if($op==='add'||$op==='update'){
    $v=lu_clean_product($data);$id=$op==='update'?lu_id($data['ref']??''):0;
    $photo=lu_save_photo();$db->beginTransaction();
    try{
        if($id){$old=lu_product($db,$branch,$id,true);$code=$v['code']?:$old['product_code'];
          $stmt=$db->prepare('UPDATE lube_products SET name=:n,sku=:c,product_type=:t,unit=:u,hsn_code=:h,tax_rate=:g,selling_price=:m,pieces_per_box=:box,image_path=COALESCE(:photo,image_path),updated_by=:user WHERE id=:id AND company_id=:b');
          $stmt->execute([':n'=>$v['name'],':c'=>$code,':t'=>$v['type'],':u'=>$v['unit'],':h'=>$v['hsn']?:null,':g'=>$v['gst'],':m'=>$v['mrp'],':box'=>$v['box'],':photo'=>$photo,':user'=>$actor,':id'=>$id,':b'=>$company]);
        }else{$code=$v['code']?:('LUB-'.strtoupper(bin2hex(random_bytes(5))));
          $orderStmt=$db->prepare('SELECT COALESCE(MAX(display_order),0)+1 FROM lube_products WHERE company_id=:b');$orderStmt->execute([':b'=>$company]);$order=(int)$orderStmt->fetchColumn();
          $stmt=$db->prepare('INSERT INTO lube_products(company_id,sku,name,product_type,unit,hsn_code,tax_rate,selling_price,pieces_per_box,image_path,display_order,created_by) VALUES(:b,:c,:n,:t,:u,:h,:g,:m,:box,:photo,:ord,:user)');
          $stmt->execute([':b'=>$company,':ord'=>$order,':c'=>$code,':n'=>$v['name'],':t'=>$v['type'],':u'=>$v['unit'],':h'=>$v['hsn']?:null,':g'=>$v['gst'],':m'=>$v['mrp'],':box'=>$v['box'],':photo'=>$photo,':user'=>$actor]);$id=(int)$db->lastInsertId();
          lu_stock_locked($db,$branch,$id,1);lu_stock_locked($db,$branch,$id,2);
        }
        $db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();if($e instanceof PDOException&&$e->getCode()==='23000')json_error('Product code already exists in this business.',409);throw $e;}
    audit_log($actor,$op==='add'?ACTION_CREATE:ACTION_UPDATE,['branch_id'=>$branch,'menu_id'=>(int)$access['menu']['id'],'record_id'=>$id]);
    json_success($op==='add'?'Lube created.':'Lube updated.',['ref'=>lu_ref($id)]);
}
if($op==='bulk_add'||$op==='import'){
    $items=[];
    if($op==='bulk_add'){
        foreach(($data['items']??[]) as $r){if(!is_array($r)||trim((string)($r['name']??''))==='')continue;$items[]=lu_clean_product($r);}
    }else{
        if(!isset($_FILES['sheet'])||($_FILES['sheet']['error']??-1)!==UPLOAD_ERR_OK||($_FILES['sheet']['size']??0)>3*1024*1024)json_error('Upload an XLSX/CSV smaller than 3 MB.',422);
        $rows=lu_excel_rows((string)$_FILES['sheet']['name']);
        $headers=array_map(static fn($s)=>strtolower(trim(preg_replace('/^\xEF\xBB\xBF/','',(string)$s))),$rows[0]);
        foreach(array_slice($rows,1) as $index=>$r){if(count(array_filter($r,static fn($v)=>trim((string)$v)!==''))===0)continue;
          $vals=[];foreach($headers as $i=>$header)$vals[$header]=$r[$i]??'';
          if(empty($vals['name']))json_error('Product name required at spreadsheet row '.($index+2),422);
          $mapped=['name'=>$vals['name'],'mrp'=>$vals['mrp']??0,'gst_rate'=>$vals['gst_rate']??18,
            'unit'=>$vals['unit']??'Pieces','hsn_code'=>$vals['hsn_code']??'','product_code'=>$vals['product_code']??'',
            'pieces_per_box'=>$vals['pieces_per_box']??1,'product_type'=>$vals['product_type']??1];
          $items[]=lu_clean_product($mapped);
        }
    }
    if(!$items||count($items)>1000)json_error('Enter 1 to 1000 valid products.',422);
    $db->beginTransaction();$ids=[];
    try{
        $order=(int)$db->query('SELECT COALESCE(MAX(display_order),0) FROM lube_products WHERE company_id='.(int)$company)->fetchColumn();
        $stmt=$db->prepare('INSERT INTO lube_products(company_id,sku,name,product_type,unit,hsn_code,tax_rate,selling_price,pieces_per_box,display_order,created_by) VALUES(:b,:c,:n,:t,:u,:h,:g,:m,:box,:o,:user)');
        foreach($items as $v){$code=$v['code']?:'LUB-'.strtoupper(bin2hex(random_bytes(5)));$order++;
          $stmt->execute([':b'=>$company,':c'=>$code,':n'=>$v['name'],':t'=>$v['type'],':u'=>$v['unit'],':h'=>$v['hsn']?:null,':g'=>$v['gst'],':m'=>$v['mrp'],':box'=>$v['box'],':o'=>$order,':user'=>$actor]);
          $id=(int)$db->lastInsertId();$ids[]=$id;lu_stock_locked($db,$branch,$id,1);lu_stock_locked($db,$branch,$id,2);
        }$db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();if($e instanceof PDOException&&$e->getCode()==='23000')json_error('Duplicate product code. No products were imported.',409);throw $e;}
    audit_log($actor,ACTION_CREATE,['branch_id'=>$branch,'menu_id'=>(int)$access['menu']['id'],'new_data'=>['created_count'=>count($ids)]]);
    json_success(count($ids).' lubes added.',['count'=>count($ids)]);
}
if($op==='bulk_update'){
    $rows=$data['items']??null;
    if(!is_array($rows)||count($rows)<1||count($rows)>500){json_error('Select between 1 and 500 changed products.',422);}
    $updates=[];
    foreach($rows as $row){
        if(!is_array($row))json_error('Invalid bulk update row.',422);
        $id=lu_id($row['ref']??'');
        if(isset($updates[$id]))json_error('The same product was submitted twice.',422);
        $updates[$id]=lu_clean_product($row);
    }
    // Lock existing rows in stable ID order and validate ownership before any update.
    ksort($updates,SORT_NUMERIC);
    $db->beginTransaction();
    try{
        $get=$db->prepare('SELECT id,sku FROM lube_products WHERE id=:id AND company_id=:company FOR UPDATE');
        $write=$db->prepare('UPDATE lube_products SET name=:name,sku=:sku,product_type=:type,unit=:unit,
            hsn_code=:hsn,tax_rate=:gst,selling_price=:mrp,pieces_per_box=:box,updated_by=:actor
            WHERE id=:id AND company_id=:company');
        foreach($updates as $id=>$v){
            $get->execute([':id'=>$id,':company'=>$company]);$old=$get->fetch(PDO::FETCH_ASSOC);
            if(!$old)json_error('A product does not belong to the logged-in business.',403);
            $code=$v['code']?:$old['sku'];
            $write->execute([':name'=>$v['name'],':sku'=>$code,':type'=>$v['type'],':unit'=>$v['unit'],
                ':hsn'=>$v['hsn']?:null,':gst'=>$v['gst'],':mrp'=>$v['mrp'],':box'=>$v['box'],
                ':actor'=>$actor,':id'=>$id,':company'=>$company]);
        }
        $db->commit();
    }catch(Throwable $e){
        if($db->inTransaction())$db->rollBack();
        if($e instanceof PDOException&&$e->getCode()==='23000')json_error('A product code already exists. No changes were saved.',409);
        throw $e;
    }
    audit_log($actor,ACTION_UPDATE,['branch_id'=>$branch,'menu_id'=>(int)$access['menu']['id'],
       'new_data'=>['bulk_update_count'=>count($updates)]]);
    json_success(count($updates).' lubricant products updated.',['updated'=>count($updates)]);
}
if($op==='status'){
    $id=lu_id($data['ref']??'');$status=(int)($data['status']??-1);if(!in_array($status,[0,1],true))json_error('Invalid status.',422);
    lu_product($db,$branch,$id);$s=$db->prepare('UPDATE lube_products SET status=:s,updated_by=:u WHERE id=:id AND company_id=:b');$s->execute([':s'=>$status,':u'=>$actor,':id'=>$id,':b'=>$company]);
    audit_log($actor,ACTION_UPDATE,['branch_id'=>$branch,'menu_id'=>(int)$access['menu']['id'],'record_id'=>$id]);
    json_success($status?'Lube activated.':'Lube deactivated.');
}
if($op==='reorder'){
    $refs=$data['refs']??[];if(!is_array($refs)||!$refs||count($refs)>1000)json_error('Invalid order.',422);
    $ids=array_map('lu_id',$refs);if(count(array_unique($ids))!==count($ids))json_error('Duplicate products in order.',422);
    $s=$db->prepare('SELECT COUNT(*) FROM lube_products WHERE company_id=:b');$s->execute([':b'=>$company]);
    if((int)$s->fetchColumn()!==count($ids))json_error('Reorder all company products, including inactive ones.',422);
    $db->beginTransaction();try{$s=$db->prepare('UPDATE lube_products SET display_order=:sort,updated_by=:u WHERE id=:id AND company_id=:b');foreach($ids as $i=>$id){$s->execute([':sort'=>$i+1,':u'=>$actor,':id'=>$id,':b'=>$company]);if($s->rowCount()===0)lu_product($db,$branch,$id);} $db->commit();}
    catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}json_success('Lube display order saved.');
}
if($op==='transfer'){
    $ids=[];foreach(($data['items']??[]) as $item){if(!is_array($item))continue;$id=lu_id($item['ref']??'');$qty=lu_decimal($item['quantity']??'0','transfer quantity',100000000,3);
      if($qty>0){if(isset($ids[$id]))json_error('Duplicate product in transfer.',422);$ids[$id]=$qty;}}
    if(!$ids||count($ids)>500)json_error('Enter at least one positive transfer quantity.',422);
    $from=(int)($data['from_location']??0);if(!in_array($from,[1,2],true))json_error('Invalid source location.',422);
    $to=$from===1?2:1;$ref='TRF-'.strtoupper(bin2hex(random_bytes(7)));$notes=trim((string)($data['notes']??''));if(mb_strlen($notes)>255)json_error('Notes too long.',422);
    ksort($ids,SORT_NUMERIC);$db->beginTransaction();try{
      foreach($ids as $id=>$qty){$p=lu_product($db,$branch,$id,true);if(!(int)$p['status'])json_error('Inactive products cannot be transferred.',422);
         lu_move($db,$branch,$id,$from,-$qty,3,$ref,$notes?:null,$actor,(float)$p['average_cost']);
         lu_move($db,$branch,$id,$to,$qty,3,$ref,$notes?:null,$actor,(float)$p['average_cost']);}
      $db->commit();}catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    audit_log($actor,ACTION_UPDATE,['branch_id'=>$branch,'menu_id'=>(int)$access['menu']['id'],'new_data'=>['transfer'=>$ref,'items'=>count($ids)]]);
    json_success('Transfer completed. Both stock locations updated.',['reference'=>$ref]);
}
if($op==='purchase'){
    $supplier=trim((string)($data['supplier_name']??''));$invoice=trim((string)($data['invoice_no']??''));
    if($supplier===''||mb_strlen($supplier)>190||$invoice===''||mb_strlen($invoice)>100)json_error('Supplier and invoice number are required.',422);
    $day=lu_day($data['purchase_date']??'');$kind=(int)($data['purchase_kind']??1);if(!in_array($kind,[1,2],true))json_error('Invalid purchase kind.',422);
    $loc=(int)($data['location_type']??1);if(!in_array($loc,[1,2],true))json_error('Select stock destination.',422);
    $mode=trim((string)($data['payment_mode']??''));if(!in_array($mode,['Cash','UPI','Card','Bank','Credit'],true))json_error('Select a payment mode.',422);
    $notes=trim((string)($data['notes']??''));if(mb_strlen($notes)>255)json_error('Notes too long.',422);
    $lines=$data['items']??[];if(!is_array($lines)||!$lines||count($lines)>200)json_error('Add purchase products.',422);
    $db->beginTransaction();try{
      // Serialize supplier creation on branch row (prevents concurrent duplicate-name inserts).
      $db->prepare('SELECT id FROM branches WHERE id=? FOR UPDATE')->execute([$branch]);
      $s=$db->prepare('SELECT id,status FROM lube_suppliers WHERE branch_id=? AND name=? LIMIT 1 FOR UPDATE');
      $s->execute([$branch,$supplier]);$supplierRow=$s->fetch(PDO::FETCH_ASSOC);
      if($supplierRow){
        if(!(int)$supplierRow['status'])json_error('This supplier is inactive. Reactivate it from Vendors first.',409);
        $supplierId=(int)$supplierRow['id'];
      }else{
        $s=$db->prepare('INSERT INTO lube_suppliers(branch_id,name,created_by) VALUES(?,?,?)');
        $s->execute([$branch,$supplier,$actor]);$supplierId=(int)$db->lastInsertId();
      }
      $clean=[];$seen=[];$net=0;$tax=0;
      foreach($lines as $i=>$r){if(!is_array($r))continue;$id=lu_id($r['ref']??'');if(isset($seen[$id]))json_error('Product selected twice. Combine quantities.',422);$seen[$id]=true;
        $p=lu_product($db,$branch,$id,true);if(!(int)$p['status'])json_error('Cannot purchase inactive products.',422);
        $boxes=filter_var($r['boxes']??0,FILTER_VALIDATE_INT);if($boxes===false||$boxes<0||$boxes>100000)json_error('Invalid box quantity.',422);
        $loose=lu_decimal($r['pieces']??'0','loose pieces',100000000,3);
        $qty=round($boxes*(int)$p['pieces_per_box']+$loose,3);if($qty<=0||$qty>100000000)json_error('Enter purchase quantity.',422);
        $rate=lu_decimal($r['rate']??'0','purchase rate',9999999,4);if($rate<=0)json_error('Purchase rate must be greater than zero.',422);
        $discount=lu_decimal($r['discount']??'0','discount',99999999,2);
        $gross=round($qty*$rate,2);if($discount>$gross)json_error('Discount cannot exceed row gross.',422);
        $taxable=round($gross-$discount,2);$gst=round($taxable*(float)$p['gst_rate']/100,2);
        $clean[]=['id'=>$id,'boxes'=>$boxes,'loose'=>$loose,'qty'=>$qty,'rate'=>$rate,'discount'=>$discount,'taxable'=>$taxable,'gst'=>$gst,'gst_rate'=>(float)$p['gst_rate'],'old_cost'=>(float)$p['average_cost']];
        $net+=$taxable;$tax+=$gst;
      }
      if(!$clean)json_error('Enter at least one product.',422);
      $net=round($net,2);$tax=round($tax,2);$total=round($net+$tax,2);
      $s=$db->prepare('INSERT INTO lube_purchases(branch_id,supplier_id,supplier_name,invoice_no,purchase_date,purchase_kind,location_type,payment_mode,taxable,gst_amount,grand_total,notes,created_by) VALUES(:b,:supplier_id,:supplier,:inv,:day,:kind,:loc,:mode,:net,:tax,:total,:notes,:user)');
      $s->execute([':b'=>$branch,':supplier_id'=>$supplierId,':supplier'=>$supplier,':inv'=>$invoice,':day'=>$day,':kind'=>$kind,':loc'=>$loc,':mode'=>$mode,':net'=>$net,':tax'=>$tax,':total'=>$total,':notes'=>$notes?:null,':user'=>$actor]);$purchaseId=(int)$db->lastInsertId();
      $lineStmt=$db->prepare('INSERT INTO lube_purchase_lines(purchase_id,product_id,boxes,loose_pieces,total_pieces,purchase_rate,discount_amount,taxable,gst_rate,gst_amount,line_total) VALUES(:h,:p,:boxes,:pieces,:qty,:rate,:disc,:taxable,:gst_rate,:gst,:total)');
      foreach($clean as $r){
        $lineStmt->execute([':h'=>$purchaseId,':p'=>$r['id'],':boxes'=>$r['boxes'],':pieces'=>$r['loose'],':qty'=>$r['qty'],':rate'=>$r['rate'],':disc'=>$r['discount'],':taxable'=>$r['taxable'],':gst_rate'=>$r['gst_rate'],':gst'=>$r['gst'],':total'=>round($r['taxable']+$r['gst'],2)]);
        $g=lu_stock_locked($db,$branch,$r['id'],1);$t=lu_stock_locked($db,$branch,$r['id'],2);
        $prior=$g+$t;
        $s=$db->prepare('SELECT location_type,average_cost FROM lube_location_stock WHERE branch_id=? AND product_id=? FOR UPDATE');
        $s->execute([$branch,$r['id']]);$costs=[];
        foreach($s->fetchAll(PDO::FETCH_ASSOC) as $costRow)$costs[(int)$costRow['location_type']]=(float)$costRow['average_cost'];
        $oldValue=$g*($costs[1]??0)+$t*($costs[2]??0);
        $cost=$r['taxable']/$r['qty'];$avg=round(($oldValue+$r['taxable'])/($prior+$r['qty']),4);
        $s=$db->prepare('UPDATE lube_location_stock SET average_cost=:cost WHERE branch_id=:b AND product_id=:p');$s->execute([':cost'=>$avg,':p'=>$r['id'],':b'=>$branch]);
        lu_move($db,$branch,$r['id'],$loc,$r['qty'],$kind===1?1:2,'PUR-'.$purchaseId,$notes?:null,$actor,$cost,$day);
      }
      $db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();if($e instanceof PDOException&&$e->getCode()==='23000')json_error('This supplier invoice is already recorded in your branch. Stock was not added twice.',409);throw $e;}
    audit_log($actor,ACTION_CREATE,['branch_id'=>$branch,'menu_id'=>(int)$access['menu']['id'],'record_id'=>$purchaseId,'new_data'=>['invoice'=>$invoice,'total'=>$total]]);
    json_success('Purchase saved and stock updated.',['purchase_id'=>$purchaseId,'total'=>$total]);
}
json_error('Unsupported Lubes operation.',422);
