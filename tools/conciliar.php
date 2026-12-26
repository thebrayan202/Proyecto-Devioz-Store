<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../includes/yape_order_snapshots.php';
require_once __DIR__.'/../includes/culqi.php';
$cfg = culqi_config();
$code = $argv[1] ?? '';
$chargeId = $argv[2] ?? '';
$stmt = db()->prepare("SELECT * FROM yape_orders WHERE order_code=? AND metodo_pago='tarjeta' AND status='pendiente' AND created_at < DATE_SUB(NOW(), INTERVAL 5 MINUTE)");
$stmt->execute([$code]);
$order = $stmt->fetch();
if (!$order || !$cfg['enabled']) exit("Comprueba el pedido, las llaves y espera al menos 5 minutos.\n");
if ($chargeId === '--rechazo-confirmado' && ($argv[3] ?? '') === $code) {
    echo culqi_settle(db(), (int)$order['id'], 'declined', null), PHP_EOL;
    exit;
}
if (!preg_match('/^chr_' . $cfg['mode'] . '_[a-zA-Z0-9]+$/D', $chargeId)) exit("Indica el identificador del cargo.\n");
[$http,$data] = culqi_request($cfg,null,$chargeId);
if (($data['id'] ?? '') !== $chargeId || culqi_decision($http,$data,$order,$cfg['mode']) !== 'approved') {
    exit("Sin confirmación. El pedido sigue pendiente.\n");
}
echo culqi_settle(db(),(int)$order['id'],'approved',$chargeId), PHP_EOL;
