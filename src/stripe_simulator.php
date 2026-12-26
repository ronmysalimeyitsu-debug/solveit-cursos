<?php
declare(strict_types=1);

/*
 * Simulador local de Stripe Checkout Sessions (solo activo fuera de producción con STRIPE_MODE=simulator).
 * Emula:
 *  - POST /v1/checkout/sessions
 *  - GET  /v1/checkout/sessions/{id}
 *  - GET  /v1/charges/{id}
 *  - Webhooks firmados con HMAC-SHA256 real (cabecera Stripe-Signature: t=...,v1=...)
 *    para checkout.session.completed (paid / unpaid), checkout.session.expired y charge.dispute.created.
 */

function stripe_sim_enabled(): bool
{
    return env('APP_ENV') !== 'production' && (string) env('STRIPE_MODE', 'test') === 'simulator';
}

function stripe_sim_webhook_secret(): string
{
    return (string) (env('STRIPE_WEBHOOK_SECRET') ?: 'sim_placeholder_local');
}

function stripe_sim_dir(): string
{
    $dir = RAIZ . '/storage/stripe_sim';
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    return $dir;
}

function stripe_sim_sessions_file(): string
{
    return stripe_sim_dir() . '/sessions.json';
}

function stripe_sim_load_sessions(): array
{
    $file = stripe_sim_sessions_file();
    if (!is_file($file)) {
        return [];
    }
    $decoded = json_decode((string) file_get_contents($file), true);
    return is_array($decoded) ? $decoded : [];
}

function stripe_sim_save_sessions(array $sessions): void
{
    file_put_contents(
        stripe_sim_sessions_file(),
        (string) json_encode($sessions, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        LOCK_EX
    );
}

/** Crea una Checkout Session simulada con el mismo esquema de campos que Stripe API. */
function stripe_sim_create_session(array $params): array
{
    $lineItem = $params['line_items'][0]['price_data'] ?? [];
    $amountTotal = (int) ($lineItem['unit_amount'] ?? 0);
    $currency = strtolower((string) ($lineItem['currency'] ?? 'usd'));
    $productName = (string) ($lineItem['product_data']['name'] ?? 'Curso SolveIT');
    $referencia = (string) ($params['client_reference_id'] ?? ($params['metadata']['referencia'] ?? ''));

    if ($amountTotal <= 0 || $referencia === '') {
        return [
            'status' => 400,
            'data'   => ['error' => ['message' => 'Parámetros inválidos para la sesión simulada de Stripe.']],
        ];
    }

    $sessionId = 'cs_sim_' . bin2hex(random_bytes(10));
    $paymentIntentId = 'pi_sim_' . bin2hex(random_bytes(10));
    $chargeId = 'ch_sim_' . bin2hex(random_bytes(10));
    $expiresAt = isset($params['expires_at']) ? (int) $params['expires_at'] : (time() + 1800);
    $checkoutUrl = app_url('/simulador/stripe/checkout.php?session=' . rawurlencode($sessionId));

    $session = [
        'id'                  => $sessionId,
        'object'              => 'checkout.session',
        'mode'                => 'payment',
        'status'              => 'open',
        'payment_status'      => 'unpaid',
        'payment_intent'      => $paymentIntentId,
        'charge_id'           => $chargeId,
        'amount_total'        => $amountTotal,
        'currency'            => $currency,
        'client_reference_id' => $referencia,
        'customer_email'      => (string) ($params['customer_email'] ?? ''),
        'product_name'        => $productName,
        'success_url'         => (string) ($params['success_url'] ?? app_url('/gracias.php?orden=' . rawurlencode($referencia))),
        'cancel_url'          => (string) ($params['cancel_url'] ?? app_url('/')),
        'expires_at'          => $expiresAt,
        'created'             => time(),
        'url'                 => $checkoutUrl,
        'metadata'            => is_array($params['metadata'] ?? null) ? $params['metadata'] : [],
    ];

    $sessions = stripe_sim_load_sessions();
    $sessions[$sessionId] = $session;
    stripe_sim_save_sessions($sessions);

    return ['status' => 200, 'data' => $session];
}

/** Obtiene una Checkout Session simulada y vence automáticamente si ya expiró. */
function stripe_sim_get_session(string $sessionId): ?array
{
    $sessions = stripe_sim_load_sessions();
    if (!isset($sessions[$sessionId])) {
        return null;
    }

    $session = $sessions[$sessionId];
    if (($session['status'] ?? '') === 'open' && ($session['payment_status'] ?? '') !== 'paid' && (int) ($session['expires_at'] ?? 0) <= time()) {
        $session['status'] = 'expired';
        $sessions[$sessionId] = $session;
        stripe_sim_save_sessions($sessions);
    }

    return $session;
}

/** Busca una sesión simulada por client_reference_id (referencia interna). */
function stripe_sim_find_by_reference(string $referencia): ?array
{
    foreach (stripe_sim_load_sessions() as $session) {
        if (($session['client_reference_id'] ?? '') === $referencia) {
            return $session;
        }
    }
    return null;
}

/** Actualiza campos de una sesión simulada. */
function stripe_sim_update_session(string $sessionId, array $patch): ?array
{
    $sessions = stripe_sim_load_sessions();
    if (!isset($sessions[$sessionId])) {
        return null;
    }
    $sessions[$sessionId] = array_merge($sessions[$sessionId], $patch);
    stripe_sim_save_sessions($sessions);
    return $sessions[$sessionId];
}

/** Obtiene un objeto charge simulado vinculado a su payment_intent y metadata. */
function stripe_sim_get_charge(string $chargeId): ?array
{
    foreach (stripe_sim_load_sessions() as $session) {
        if (($session['charge_id'] ?? '') === $chargeId) {
            return [
                'id'             => $chargeId,
                'object'         => 'charge',
                'payment_intent' => (string) ($session['payment_intent'] ?? ''),
                'amount'         => (int) ($session['amount_total'] ?? 0),
                'currency'       => (string) ($session['currency'] ?? 'usd'),
                'metadata'       => is_array($session['metadata'] ?? null) ? $session['metadata'] : [],
            ];
        }
    }
    return null;
}

/** Construye un evento Stripe y firma Stripe-Signature usando HMAC-SHA256 real. */
function stripe_sim_build_signed_webhook(string $eventType, array $dataObject, ?int $timestamp = null, ?string $eventId = null): array
{
    $ts = $timestamp ?? time();
    $event = [
        'id'      => $eventId ?? ('evt_sim_' . bin2hex(random_bytes(10))),
        'object'  => 'event',
        'type'    => $eventType,
        'created' => $ts,
        'data'    => [
            'object' => $dataObject,
        ],
    ];

    $body = (string) json_encode($event, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $sig = hash_hmac('sha256', $ts . '.' . $body, stripe_sim_webhook_secret());

    return [
        'body'      => $body,
        'signature' => "t={$ts},v1={$sig}",
        'event_id'  => (string) $event['id'],
    ];
}
