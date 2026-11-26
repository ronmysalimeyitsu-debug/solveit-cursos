<?php
declare(strict_types=1);

/*
 * Simulador del chat para la réplica local. El widget real envía cada mensaje
 * a n8n, que crea leads en Kommo; aquí solo se responde un texto fijo con el
 * mismo formato ({reply, conversation_id, lead_id}) para que el widget funcione.
 */
header('Content-Type: application/json; charset=utf-8');

echo json_encode([
    'reply'           => 'Réplica local: el chat real está desactivado. En el sitio publicado aquí responde Solvito.',
    'conversation_id' => 'replica-local',
    'lead_id'         => null,
], JSON_UNESCAPED_UNICODE);
