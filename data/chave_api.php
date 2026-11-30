<?php

require __DIR__ . '/auth_api.php';
require_once __DIR__ . '/pdo.php';
header('Cache-Control: no-store, private');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo json_encode(['erro' => 'Método não permitido.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$chaveId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if ($chaveId === false || $chaveId < 1) {
    http_response_code(400);
    echo json_encode(['erro' => 'Key inválida.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $consulta = abyssPdo()->prepare(
        "SELECT c.chave
         FROM chaves_jogo c
         INNER JOIN pedidos p ON p.id_pedido=c.id_pedido
         WHERE c.id_chave=:chave AND c.id_usuario=:usuario
           AND c.status='liberada' AND p.id_usuario=:dono
           AND p.status_pagamento='pago'
         LIMIT 1"
    );
    $consulta->execute([
        'chave' => $chaveId,
        'usuario' => $usuarioApiId,
        'dono' => $usuarioApiId,
    ]);
    $registro = $consulta->fetch();
    if (!$registro) {
        http_response_code(404);
        echo json_encode(['error' => 'A key não está disponível para este perfil.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode(['success' => true, 'key' => $registro['chave']], JSON_UNESCAPED_UNICODE);
} catch (PDOException $erro) {
    error_log('Falha ao carregar key da biblioteca: ' . $erro->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Não foi possível carregar a key agora.'], JSON_UNESCAPED_UNICODE);
} catch (RuntimeException $erro) {
    error_log('Falha de configuração da API de keys: ' . $erro->getMessage());
    http_response_code(503);
    echo json_encode(['error' => $erro->getMessage()], JSON_UNESCAPED_UNICODE);
}
