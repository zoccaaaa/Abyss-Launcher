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

try {
    $consulta = abyssPdo()->prepare(
        'SELECT COUNT(*) FROM notificacoes WHERE id_usuario=:usuario AND lida_em IS NULL'
    );
    $consulta->execute(['usuario' => $usuarioApiId]);
    echo json_encode([
        'success' => true,
        'nao_lidas' => (int) $consulta->fetchColumn(),
    ], JSON_UNESCAPED_UNICODE);
} catch (PDOException $erro) {
    error_log('Falha ao contar notificações: ' . $erro->getMessage());
    http_response_code(500);
    echo json_encode(['erro' => 'Não foi possível atualizar as notificações.'], JSON_UNESCAPED_UNICODE);
} catch (RuntimeException $erro) {
    error_log('Falha de configuração de notificações: ' . $erro->getMessage());
    http_response_code(503);
    echo json_encode(['erro' => $erro->getMessage()], JSON_UNESCAPED_UNICODE);
}
