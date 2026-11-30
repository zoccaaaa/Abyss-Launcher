<?php

function lerFavoritos(): array
{
    $arquivo = __DIR__ . '/data/favoritos.json';
    if (!is_file($arquivo)) {
        return [];
    }

    $conteudo = file_get_contents($arquivo);
    $favoritos = is_string($conteudo) ? json_decode($conteudo, true) : null;
    return is_array($favoritos) ? $favoritos : [];
}

/** @return mixed Resultado devolvido pela função de atualização. */
function alterarFavoritos(callable $atualizar)
{
    $arquivoLock = __DIR__ . '/data/favoritos.lock';
    $lock = fopen($arquivoLock, 'c');
    if ($lock === false || !flock($lock, LOCK_EX)) {
        throw new RuntimeException('Não foi possível bloquear o arquivo de favoritos.');
    }

    try {
        $estado = $atualizar(lerFavoritos());
        if (!is_array($estado) || !isset($estado['itens']) || !is_array($estado['itens'])) {
            throw new RuntimeException('A atualização de favoritos é inválida.');
        }

        $json = json_encode(array_values($estado['itens']), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json) || file_put_contents(__DIR__ . '/data/favoritos.json', $json . PHP_EOL, LOCK_EX) === false) {
            throw new RuntimeException('Não foi possível salvar os favoritos em data/favoritos.json.');
        }

        return $estado['resultado'] ?? null;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}
