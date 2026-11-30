<?php

function usuarioFavoritosAtual(): ?int
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    $idUsuario = filter_var($_SESSION['usuario_id'] ?? null, FILTER_VALIDATE_INT);
    if ($idUsuario !== false && $idUsuario > 0) {
        return $idUsuario;
    }
    return null;
}

function chaveFavoritosAtual(): string
{
    $idUsuario = usuarioFavoritosAtual();
    if ($idUsuario === null) {
        throw new RuntimeException('Você precisa fazer login para acessar esse recurso.');
    }
    return 'usuario:' . $idUsuario;
}

function lerDadosFavoritos(): array
{
    $arquivo = __DIR__ . '/data/favoritos.json';
    if (!is_file($arquivo)) {
        return [];
    }

    $conteudo = file_get_contents($arquivo);
    if (!is_string($conteudo)) {
        throw new RuntimeException('Não foi possível ler data/favoritos.json.');
    }

    $dados = json_decode($conteudo, true);
    if (!is_array($dados) || json_last_error() !== JSON_ERROR_NONE) {
        throw new RuntimeException('O arquivo data/favoritos.json contém dados inválidos.');
    }
    return $dados;
}

function normalizarDadosFavoritos(array $dados, string $chave, bool &$alterado): array
{
    $chaves = array_keys($dados);
    $ehListaLegada = $dados === [] || $chaves === range(0, count($dados) - 1);
    if ($ehListaLegada) {
        if ($dados === []) {
            return [];
        }

        $alterado = true;
        if (strpos($chave, 'usuario:') === 0) {
            return [$chave => array_values($dados)];
        }
        return ['__legado_compartilhado' => array_values($dados)];
    }

    if (strpos($chave, 'usuario:') === 0 && isset($dados['__legado_compartilhado'])) {
        $legado = is_array($dados['__legado_compartilhado']) ? $dados['__legado_compartilhado'] : [];
        $atuais = is_array($dados[$chave] ?? null) ? $dados[$chave] : [];
        $dados[$chave] = array_values(array_merge($legado, $atuais));
        unset($dados['__legado_compartilhado']);
        $alterado = true;
    }

    return $dados;
}

function salvarDadosFavoritos(array $dados): void
{
    $json = json_encode($dados, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($json) || file_put_contents(__DIR__ . '/data/favoritos.json', $json . PHP_EOL, LOCK_EX) === false) {
        throw new RuntimeException('Não foi possível salvar data/favoritos.json.');
    }
}

function lerFavoritos(): array
{
    if (usuarioFavoritosAtual() === null) {
        return [];
    }

    $chave = chaveFavoritosAtual();
    $lock = fopen(__DIR__ . '/data/favoritos.lock', 'c');
    if ($lock === false) {
        throw new RuntimeException('Não foi possível abrir o bloqueio dos favoritos.');
    }
    if (!flock($lock, LOCK_EX)) {
        fclose($lock);
        throw new RuntimeException('Não foi possível bloquear os favoritos para leitura.');
    }

    try {
        $alterado = false;
        $dados = normalizarDadosFavoritos(lerDadosFavoritos(), $chave, $alterado);
        if ($alterado) {
            salvarDadosFavoritos($dados);
        }

        $favoritos = $dados[$chave] ?? [];
        if (!is_array($favoritos)) {
            throw new RuntimeException('Os favoritos deste perfil estão em formato inválido.');
        }
        return $favoritos;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/** @return mixed Resultado devolvido pela função de atualização. */
function alterarFavoritos(callable $atualizar)
{
    $chave = chaveFavoritosAtual();
    $lock = fopen(__DIR__ . '/data/favoritos.lock', 'c');
    if ($lock === false) {
        throw new RuntimeException('Não foi possível abrir o bloqueio dos favoritos.');
    }
    if (!flock($lock, LOCK_EX)) {
        fclose($lock);
        throw new RuntimeException('Não foi possível bloquear os favoritos.');
    }

    try {
        $alterado = false;
        $dados = normalizarDadosFavoritos(lerDadosFavoritos(), $chave, $alterado);
        $favoritos = $dados[$chave] ?? [];
        if (!is_array($favoritos)) {
            throw new RuntimeException('Os favoritos deste perfil estão em formato inválido.');
        }

        $estado = $atualizar($favoritos);
        if (!is_array($estado) || !isset($estado['itens']) || !is_array($estado['itens'])) {
            throw new RuntimeException('A atualização de favoritos é inválida.');
        }

        $dados[$chave] = array_values($estado['itens']);
        salvarDadosFavoritos($dados);
        return $estado['resultado'] ?? null;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}
