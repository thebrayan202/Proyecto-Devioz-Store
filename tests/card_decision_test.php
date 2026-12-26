<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/culqi.php';
$order = ['order_code'=>'TARJETA-1', 'expected_amount'=>'12.50'];
$ok = ['id'=>'chr_test_123456', 'object'=>'charge', 'paid'=>true, 'amount'=>1250,
    'currency_code'=>'PEN','outcome'=>['type'=>'venta_exitosa'],'metadata'=>['order_code'=>'TARJETA-1']];
assert(culqi_decision(201,$ok,$order,'test') === 'approved');
foreach (['id'=>'chr_live_123456','object'=>'token','paid'=>false,'capture'=>false,'currency_code'=>'USD',
          'amount'=>1200,'metadata'=>[],'outcome'=>[],'amount_refunded'=>1250] as $key=>$value) {
    assert(culqi_decision(201,[$key=>$value]+$ok,$order,'test') === 'unknown');
}
assert(culqi_decision(0,[],$order,'test') === 'unknown');
assert(culqi_decision(202,$ok,$order,'test') === 'unknown');
assert(culqi_decision(400,['object'=>'error','type'=>'card_error'],$order,'test') === 'declined');
assert(!culqi_config(['CULQI_MODE'=>'test','CULQI_PUBLIC_KEY'=>'pk_live_ABC','CULQI_PRIVATE_KEY'=>'sk_live_XYZ'])['enabled']);
echo "card_decision_test OK\n";
