<?php
declare(strict_types=1);

/** @param array<string,string>|null $env */
function culqi_config(?array $env = null): array
{
    $env ??= $_ENV + $_SERVER;
    $public = trim((string) ($env['CULQI_PUBLIC_KEY'] ?? getenv('CULQI_PUBLIC_KEY') ?: ''));
    $private = trim((string) ($env['CULQI_PRIVATE_KEY'] ?? getenv('CULQI_PRIVATE_KEY') ?: ''));
    $secret = trim((string) ($env['CULQI_WEBHOOK_SECRET'] ?? getenv('CULQI_WEBHOOK_SECRET') ?: ''));
    $mode = strtolower(trim((string) ($env['CULQI_MODE'] ?? getenv('CULQI_MODE') ?: 'test')));
    $publicOk = preg_match('/^pk_(test|live)_[A-Za-z0-9]+$/', $public) === 1;
    $privateOk = preg_match('/^sk_(test|live)_[A-Za-z0-9]+$/', $private) === 1;
    $prefixMatch = $publicOk && $privateOk && substr($public, 3, 4) === substr($private, 3, 4);
    return [
        'enabled' => $prefixMatch && in_array($mode, ['test', 'live'], true) && str_starts_with($public, 'pk_' . $mode . '_'),
        'public_key' => $publicOk ? $public : '',
        'private_key' => $privateOk ? $private : '',
        'webhook_secret' => $secret,
        'mode' => in_array($mode, ['test', 'live'], true) ? $mode : 'test',
    ];
}

function culqi_public_config(array $config): array
{
    return ['enabled' => (bool) ($config['enabled'] ?? false), 'public_key' => (string) ($config['public_key'] ?? ''), 'mode' => (string) ($config['mode'] ?? 'test')];
}

function culqi_verify_charge(array $charge, array $expected): bool
{
    $amount = (int) round(((float) ($expected['amount'] ?? 0)) * 100);
    $approved = ($charge['outcome']['type'] ?? '') === 'venta_exitosa' || ($charge['paid'] ?? false) === true;
    return $approved
        && (int) ($charge['amount'] ?? 0) === $amount
        && strtoupper((string) ($charge['currency_code'] ?? '')) === strtoupper((string) ($expected['currency'] ?? 'PEN'))
        && (string) ($charge['reference_code'] ?? '') === (string) ($expected['reference'] ?? '');
}

/** @param list<string> $seenIds */
function culqi_webhook_seen(array $seenIds, string $eventId): bool
{
    return in_array($eventId, $seenIds, true);
}

/** Solo un rechazo explícito permite devolver las existencias automáticamente. */
function culqi_decision(int $http, array $result, array $order, string $mode): string
{
    if (in_array($http, [400, 402], true) && ($result['object'] ?? '') === 'error'
        && ($result['type'] ?? '') === 'card_error' && empty($result['id'])) return 'declined';

    $amount = (int) round(100 * (float) $order['expected_amount']);
    if (!in_array($http, [200, 201], true) || ($result['object'] ?? '') !== 'charge'
        || !preg_match('/^chr_' . $mode . '_[a-zA-Z0-9]+$/D', (string) ($result['id'] ?? ''))
        || ($result['amount'] ?? null) !== $amount || ($result['currency_code'] ?? '') !== 'PEN'
        || ($result['metadata']['order_code'] ?? '') !== $order['order_code']
        || ($result['outcome']['type'] ?? '') !== 'venta_exitosa'
        || ($result['paid'] ?? false) !== true || ($result['refunded'] ?? false)
        || !empty($result['amount_refunded']) || ($result['capture'] ?? true) !== true) return 'unknown';
    return 'approved';
}

/** Sin reintentos de POST. Un corte puede ocurrir después de cobrar. */
function culqi_request(array $config, ?array $payload, string $chargeId = ''): array
{
    if (!$config['enabled'] || !extension_loaded('curl')) throw new RuntimeException('Culqi no disponible.');
    $path = $payload === null ? '/' . rawurlencode($chargeId) : '';
    $ch = curl_init('https://api.culqi.com/v2/charges' . $path);
    if ($ch === false) throw new RuntimeException('No se pudo iniciar el pago.');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $config['private_key']],
    ]);
    if ($payload !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_THROW_ON_ERROR));
    $body = curl_exec($ch);
    $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $decoded = is_string($body) ? json_decode($body, true) : null;
    return [$http, is_array($decoded) ? $decoded : []];
}

function culqi_reserve_attempt(PDO $db, int $id, string $token): void
{
    $key = hash('sha256', $token);
    $db->prepare("INSERT INTO culqi_payment_events(provider_event_id, order_id, status, payload_hash)
                  VALUES(?,?, 'processing', ?)")->execute(['checkout-' . $key, $id, $key]);
}

function culqi_settle(PDO $db, int $id, string $state, ?string $chargeId): string
{
    $db->beginTransaction();
    try {
        $sql = "SELECT * FROM yape_orders WHERE id=? AND metodo_pago='tarjeta' FOR UPDATE";
        $query = $db->prepare($sql);
        $query->execute([$id]);
        $order = $query->fetch();
        if (!$order) throw new RuntimeException('No se encontró el pedido de tarjeta.');
        if ($order['status'] !== 'pendiente') {
            $db->commit();
            return $order['status'];
        }
        $ok = $state === 'approved';
        if (!in_array($state, ['approved','declined'], true) || ($ok && !$chargeId)) {
            throw new RuntimeException('No se pudo validar el cargo.');
        }
        $update = $db->prepare("UPDATE culqi_payment_events SET status=?,provider_charge_id=?
                   WHERE order_id=? AND status='processing' AND provider_event_id LIKE 'checkout-%'");
        $update->execute([$state, $chargeId, $id]);
        if ($update->rowCount() !== 1) throw new RuntimeException('Revisar el intento de cobro.');
        $query = $db->prepare('SELECT * FROM yape_order_items WHERE order_id=? ORDER BY id FOR UPDATE');
        $query->execute([$id]);
        $items = $query->fetchAll();
        $reserved = yape_lock_active_reservations($db, $id);
        yape_assert_snapshot_coherence($db, $order, $items, $reserved);
        if ($ok) {
            yape_convert_reservations($db, $reserved['rows']);
            $fulfillment = $order['tipo_despacho'] === 'entrega_rapida' ? 'listo' : 'recibido';
        } else {
            yape_release_reservations($db, $reserved, 'released');
            yape_release_manual_combo_caps($db, $items, (int) $order['inventory_snapshot_version']);
            yape_delete_provisional_movements($db, $order['order_code'], 'tarjeta');
            if ($order['coupon_id']) {
                $db->prepare('DELETE FROM coupon_usage WHERE order_id=?')->execute([$id]);
                $db->prepare('UPDATE coupons SET used_count=used_count-1 WHERE id=? AND used_count>0')->execute([$order['coupon_id']]);
            }
            $fulfillment = 'cancelado';
        }
        $status = $ok ? 'aprobado' : 'rechazado';
        $db->prepare('UPDATE yape_orders SET status=?,fulfillment_status=?,reviewed_at=NOW(),status_updated_at=NOW() WHERE id=?')
           ->execute([$status,$fulfillment,$id]);
        $db->commit();
        return $status;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

function culqi_submit(PDO $db, array $config, array $order, string $token, string $email, ?callable $request = null): string
{
    $request ??= 'culqi_request';
    [$http,$response] = $request($config, [
        'amount' => (int) round((float) $order['expected_amount'] * 100),
        'currency_code' => 'PEN', 'source_id' => $token, 'email' => $email,
        'description' => 'Devioz Store ' . $order['order_code'], 'capture' => true,
        'metadata' => ['order_code' => $order['order_code']],
    ]);
    $decision = culqi_decision($http,$response,$order,$config['mode']);
    if ($decision === 'unknown') return 'pendiente';
    return culqi_settle($db, $order['id'], $decision, $response['id'] ?? null);
}
