<?php
declare(strict_types=1);

/**
 * Fuel Station ERP: shared authoritative PHP calculations.
 * Pure functions only: no database access, dates, permission checks or writes.
 * Preserve existing operation order and rounding; money in INR unless named cents.
 * Historical snapshots remain immutable except through existing authorized corrections.
 */

// Fuel meter and rate-period testing allocation.
function erp_calc_fuel_segments(float $open,float $end,?float $rate,array $events,float $test,mixed $allocation): array {
    $start=(int)round($open*1000);$last=(int)round($end*1000);$total=(int)round($test*1000);$segments=[];
    if($last<$start||$total<0||$total>$last-$start)throw new RuntimeException('Testing exceeds meter movement.',422);
    foreach(array_merge($events,[['meter'=>$end,'rate'=>null]]) as $e){
        $stop=(int)round((float)$e['meter']*1000);
        if($stop<$start||$stop>$last)throw new RuntimeException('Invalid rate-change meter boundary.',409);
        if($stop>$start){if($rate===null||$rate<=0)throw new RuntimeException('Missing historical fuel rate.',409);$key=$start.':'.$stop;$segments[$key]=['volume'=>$stop-$start,'rate'=>$rate];}
        $start=$stop;$rate=$e['rate']===null?null:(float)$e['rate'];
    }
    $used=0;$amount=0.;$saved=[];
    if($total>0&&count($segments)>1&&(!is_array($allocation)||count($allocation)!==count($segments)))throw new RuntimeException('Allocate testing litres to each rate period in Change Readings (or Historical Rate Correction).',422);
    foreach($segments as $key=>$seg){
        if($total===0)$m=0;
        elseif(count($segments)===1)$m=$total;
        else {
            $raw=$allocation[$key]??null;
            if((!is_string($raw)&&!is_int($raw)&&!is_float($raw))||!preg_match('/^(?:0|[1-9][0-9]{0,13})(?:\.[0-9]{1,3})?$/D',trim((string)$raw)))throw new RuntimeException('Enter actual testing litres for every rate period, including zero.',422);
            $m=(int)round((float)$raw*1000);
        }
        if($m>$seg['volume'])throw new RuntimeException('Testing litres exceed the meter movement in a rate period.',422);
        $used+=$m;$saved[$key]=number_format($m/1000,3,'.','');$amount+=($seg['volume']-$m)/1000*$seg['rate'];
    }
    if($used!==$total)throw new RuntimeException('Rate-period testing litres must equal the total testing litres.',422);
    return ['amount'=>round($amount,2),'allocation'=>$saved];
}

function erp_calc_meter_volume(float $opening, float $closing): float { return round($closing-$opening,3); }
function erp_calc_net_litres(float $gross, float $testing): float { return round($gross-$testing,3); }
function erp_calc_raw_meter_net(float $opening,float $closing,float $testing): float { return $closing-$opening-$testing; }
function erp_calc_meter_net(float $opening,float $closing,float $testing): float { return max(0.,erp_calc_raw_meter_net($opening,$closing,$testing)); }

// Cashier reconciliation. Keep operation order and rounding identical to posted logic.
function erp_calc_cashier_expected(float $fuel, array $financial): float {
    $a=$financial['adjustment_sums'];
    // Cash Given is cash paid out of the drawer to credit customers, so it is not in the drawer.
    return round($fuel-$financial['credit_issued']-($financial['cash_given']??0)+$financial['lube_sales']+$financial['credit_collections']+$a['office_given']-$a['cashier_expense']-$a['advance_returned'],2);
}
function erp_calc_cashier_declared(array $tenders): float { return erp_calc_sum_amounts($tenders); }
function erp_calc_cashier_difference(float $declared,float $expected): float { return round($declared-$expected,2); }
function erp_calc_revised_expected(float $expected,float $newFuel,float $oldFuel): float { return round($expected+$newFuel-$oldFuel,2); }

// Purchase, sale, GST, discount, invoice rounding and stock valuation.
function erp_calc_line_amount(float $quantity,float $rate): float { return round($quantity*$rate,2); }
function erp_calc_discounted(float $gross,float $discount): float { return round($gross-$discount,2); }
function erp_calc_tax(float $taxable,float $rate): float { return round($taxable*$rate/100,2); }
function erp_calc_inclusive_taxable(float $total,float $rate): float { return round($total/(1+$rate/100),2); }
function erp_calc_invoice_total(float $net,float $tax,bool $roundOff): array {
    $net=round($net,2);$tax=round($tax,2);$pre=round($net+$tax,2);$total=$roundOff?round($pre,0):$pre;
    return ['net'=>$net,'tax'=>$tax,'pre'=>$pre,'total'=>$total,'round_difference'=>round($total-$pre,2)];
}
function erp_calc_pack_quantity(float $boxes,int $piecesPerBox,float $pieces): float { return round($boxes*$piecesPerBox+$pieces,3); }
function erp_calc_weighted_purchase_cost(float $prior,float $oldCost,float $taxable,float $quantity): float { return round(($prior*$oldCost+$taxable)/($prior+$quantity),4); }
function erp_calc_weighted_movement_cost(float $prior,float $rate,float $delta,float $cost,float $denominator): float { return round(($prior*$rate+$delta*$cost)/$denominator,6); }
function erp_calc_purchase_allocated_cents(int $total,int $quantity,int $totalQuantity,int $remaining,bool $last): int { return $last?$remaining:(int)floor($total*($quantity/$totalQuantity)); }
function erp_calc_purchase_unit_rate(int $cents,int $milliLitres): string { return number_format(($cents/100)/($milliLitres/1000),3,'.',''); }

// Stock and DIP. Preserve the existing distinction between gross meter and net sold litres.
function erp_calc_stock_after(float $opening,float $delta): float { return round($opening+$delta,3); }
function erp_calc_stock_variance(float $physical,float $expected): float { return round($physical-$expected,3); }
function erp_calc_tank_expected(float $opening,float $purchase,float $netMovement,float $grossMeter): float { return round($opening+$purchase+$netMovement-$grossMeter,3); }
function erp_calc_dip_sales(float $opening,float $purchase,float $netMovement,float $closing,float $testing): float { return round($opening+$purchase+$netMovement-$closing-$testing,3); }
function erp_calc_dsr_dip_sales(float $opening,float $purchase,float $closing): float { return round($opening+$purchase-$closing,3); }
function erp_calc_dip_variation_percent(float $variation,float $sold): ?float { return abs($sold)>0.0001?round(100*$variation/abs($sold),2):null; }

// Ledger balances. Cents helpers preserve integer arithmetic and signed balances.
function erp_calc_cents(float $amount): int { return (int)round($amount*100); }
function erp_calc_add_cents(int $a,int $b): int {
    if(($b>0&&$a>PHP_INT_MAX-$b)||($b<0&&$a<PHP_INT_MIN-$b))throw new RuntimeException('Ledger total exceeds supported range.',409);
    return $a+$b;
}
function erp_calc_balance_cents(int $opening,int $incoming,int $outgoing): int { return $opening+$incoming-$outgoing; }
function erp_calc_checked_balance_cents(int $opening,int $incoming,int $outgoing): int { return erp_calc_add_cents($opening,$incoming-$outgoing); }
function erp_calc_balance(float $opening,float $incoming,float $outgoing): float { return round($opening+$incoming-$outgoing,2); }
function erp_calc_due_cents(int $total,int $received): int { return max(0,$total-$received); }
function erp_calc_loan_total_cents(int $principal,int $interest): int { return $principal+$interest; }
function erp_calc_amount_cents(float $quantity,float $rate): int { return (int)round($quantity*$rate*100); }

// Salary and loyalty. Monthly salary retains calendar-day pro rata.
function erp_calc_salary_day(float $rate,float $fraction,int $salaryType,int $monthDays): float { return $salaryType===2?$rate*$fraction:($rate/$monthDays)*$fraction; }
function erp_calc_loyalty_points(float $quantity,float $pointsRate): int { return (int)floor($quantity*$pointsRate+1e-9); }

// Report summaries (posted source amounts, no transaction rewriting).
function erp_calc_sum_amounts(array $values): float { return round(array_sum(array_map('floatval',$values)),2); }
function erp_calc_money_difference(float $a,float $b): float { return round($a-$b,2); }

function erp_calc_stock_running(float $opening,float $movement): float { return $opening+$movement; }
function erp_calc_total_sales(float $fuel,float $lubes): float { return $fuel+$lubes; }
function erp_calc_active_amount_total(array $rows): float {
    return round(array_sum(array_map(static fn($row)=>(int)$row['status']===1?(float)$row['amount']:0,$rows)),2);
}
function erp_calc_meter_net_rounded(float $opening,float $closing,float $testing): float { return round(erp_calc_raw_meter_net($opening,$closing,$testing),3); }

/** Optional counted cash breakdown; null means not recorded, never a guessed breakdown. */
function erp_calc_cash_denominations(mixed $counts, string $amount): ?array {
    if ($counts === null || $counts === []) return null;
    if (!is_array($counts)) throw new RuntimeException('Invalid cash denominations.',422);
    $allowed=[500,200,100,50,20,10,5,2,1];$clean=[];$sum=0;
    foreach($counts as $value=>$count){
        if(!in_array($value,$allowed,true) || !(is_int($count)||is_string($count)) || !preg_match('/^(?:0|[1-9][0-9]{0,8})$/D',(string)$count))
            throw new RuntimeException('Use whole nonnegative denomination counts.',422);
        if((int)$count>0){$clean[$value]=(int)$count;$sum+=$value*(int)$count;}
    }
    if(!$clean) return null;
    if($sum.'.00'!==$amount) throw new RuntimeException('Denomination total must match the cash amount exactly.',422);
    krsort($clean,SORT_NUMERIC);return $clean;
}
