<?php

function cuponsPreparar(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS cupons (
            id_cupom INT NOT NULL AUTO_INCREMENT,
            codigo VARCHAR(32) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL,
            desconto_percentual DECIMAL(5,2) NOT NULL,
            ativo TINYINT(1) NOT NULL DEFAULT 1,
            criado_por INT NULL,
            criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id_cupom),
            UNIQUE KEY uq_cupons_codigo (codigo),
            KEY idx_cupons_ativo (ativo)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );

    $buscarAlice10 = $pdo->query("SELECT id_cupom FROM cupons WHERE codigo='alice10' LIMIT 1");
    if (!$buscarAlice10->fetchColumn()) {
        try {
            $semearAlice10 = $pdo->prepare(
                "INSERT INTO cupons (codigo, desconto_percentual, ativo)
                 VALUES ('alice10', 10.00, 1)"
            );
            $semearAlice10->execute();
        } catch (PDOException $erro) {
            if (($erro->errorInfo[0] ?? null) !== '23000') {
                throw $erro;
            }
        }
    }
}

function cuponsBuscar(PDO $pdo, ?string $codigo): ?array
{
    if (!is_string($codigo) || trim($codigo) === '') {
        return null;
    }

    $consulta = $pdo->prepare(
        'SELECT codigo, desconto_percentual
         FROM cupons WHERE codigo=:codigo AND ativo=1 LIMIT 1'
    );
    $consulta->execute(['codigo' => strtolower(trim($codigo))]);
    $cupom = $consulta->fetch();

    if (!is_array($cupom)) {
        return null;
    }

    return [
        'codigo' => (string) $cupom['codigo'],
        'desconto_percentual' => (float) $cupom['desconto_percentual'],
    ];
}

function cuponsListar(PDO $pdo): array
{
    $consulta = $pdo->query(
        'SELECT id_cupom, codigo, desconto_percentual, ativo, criado_em
         FROM cupons ORDER BY criado_em DESC, id_cupom DESC'
    );
    return $consulta->fetchAll();
}

function cuponsCalcularDesconto(float $subtotal, float $percentual): float
{
    $desconto = round($subtotal * $percentual / 100, 2);
    $limiteDesconto = max(0.0, round($subtotal - 0.01, 2));
    return min($desconto, $limiteDesconto);
}
