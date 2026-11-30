<?php

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
require_once __DIR__ . '/conexao.php';

header('Content-Type: application/json; charset=utf-8');

$usuarioId = filter_var($_SESSION['usuario_id'] ?? null, FILTER_VALIDATE_INT);
if ($usuarioId === false || $usuarioId < 1) {
    http_response_code(401);
    echo json_encode(['erro' => 'Faça login para continuar.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$consultaUsuario = $conn->prepare('SELECT nome, tipo, ativo FROM usuarios WHERE id_usuario=? LIMIT 1');
$consultaUsuario->bind_param('i', $usuarioId);
$consultaUsuario->execute();
$usuarioApi = $consultaUsuario->get_result()->fetch_assoc();

if (!$usuarioApi || (int) $usuarioApi['ativo'] !== 1) {
    $_SESSION = [];
    session_destroy();
    http_response_code(401);
    echo json_encode(['erro' => 'Sua sessão expirou. Faça login novamente.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$_SESSION['usuario_nome'] = $usuarioApi['nome'];
$_SESSION['usuario_tipo'] = $usuarioApi['tipo'];
$usuarioApiId = (int) $usuarioId;
