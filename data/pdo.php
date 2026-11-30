<?php

function abyssPdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    if (!in_array('mysql', PDO::getAvailableDrivers(), true)) {
        throw new RuntimeException('O driver pdo_mysql do PHP precisa estar habilitado para usar pagamentos e notificações.');
    }

    $host = getenv('ABYSS_DB_HOST') ?: 'localhost';
    $name = getenv('ABYSS_DB_NAME') ?: 'projetofinal';
    $user = getenv('ABYSS_DB_USER') ?: 'root';
    $password = getenv('ABYSS_DB_PASSWORD');
    $port = getenv('ABYSS_DB_PORT');
    if ($password === false) {
        $password = 'root';
    }

    $dsn = 'mysql:host=' . $host . ';dbname=' . $name . ';charset=utf8mb4';
    if ($port !== false && $port !== '') {
        $dsn .= ';port=' . (int) $port;
    }

    try {
        $pdo = new PDO($dsn, $user, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    } catch (PDOException $erro) {
        error_log('Falha ao conectar ao banco PDO do Abyss: ' . $erro->getMessage());
        throw new RuntimeException('Não foi possível conectar ao banco de dados para pagamentos.', 0, $erro);
    }

    return $pdo;
}
