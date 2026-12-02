<?php

function inventarioPreparar(mysqli $conn): void
{
    static $preparado = false;
    if ($preparado) {
        return;
    }

    $colunasExistentes = [];
    $resultadoColunas = $conn->query('SHOW COLUMNS FROM jogos');
    while ($coluna = $resultadoColunas->fetch_assoc()) {
        $colunasExistentes[$coluna['Field']] = true;
    }

    $colunasNecessarias = [
        'slug' => 'VARCHAR(100) NULL',
        'marca' => "VARCHAR(100) NOT NULL DEFAULT ''",
        'genero' => "VARCHAR(255) NOT NULL DEFAULT ''",
        'descricao' => 'TEXT NULL',
        'plataformas' => "VARCHAR(255) NOT NULL DEFAULT ''",
        'ativo' => 'TINYINT(1) NOT NULL DEFAULT 1',
        'destaque' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'estoque_online' => 'INT NOT NULL DEFAULT 25',
        'estoque_fisico' => 'INT NOT NULL DEFAULT 25',
        'preco_online' => 'DECIMAL(10,2) NULL',
        'preco_fisico' => 'DECIMAL(10,2) NULL',
        'customizado' => 'TINYINT(1) NOT NULL DEFAULT 0',
    ];

    foreach ($colunasNecessarias as $nome => $definicao) {
        if (!isset($colunasExistentes[$nome])) {
            $conn->query("ALTER TABLE jogos ADD COLUMN `$nome` $definicao");
        }
    }

    $indiceSlug = $conn->query("SHOW INDEX FROM jogos WHERE Key_name = 'uq_jogos_slug'");
    if ($indiceSlug->num_rows === 0) {
        $conn->query('ALTER TABLE jogos ADD UNIQUE KEY uq_jogos_slug (slug)');
    }

    $preparado = true;
}

function inventarioAliases(): array
{
    return [
        'fc-27' => 'ea-sports-fc-27',
        'lego-batman' => 'lego-batman-legado-do-cavaleiro-das-trevas',
        'rise-tomb-raider' => 'rise-of-the-tomb-raider',
    ];
}

function inventarioSlugCanonico(string $id): string
{
    $aliases = inventarioAliases();
    return $aliases[$id] ?? $id;
}

function inventarioSemear(mysqli $conn): void
{
    static $semeado = false;
    if ($semeado) {
        return;
    }

    inventarioPreparar($conn);

    $catalogoCompra = require dirname(__DIR__) . '/jogos.php';
    $carregarCatalogoPublico = static function (): array {
        $banner = [];
        $jogos = [];
        include __DIR__ . '/jogos.php';
        return $jogos;
    };
    $catalogoPublico = $carregarCatalogoPublico();

    $quantidadeAtual = (int) $conn->query(
        'SELECT COUNT(*) AS total FROM jogos WHERE customizado=0 AND slug IS NOT NULL'
    )->fetch_assoc()['total'];
    if ($quantidadeAtual >= count($catalogoCompra)) {
        $marcasVazias = (int) $conn->query(
            "SELECT COUNT(*) AS total FROM jogos WHERE customizado=0 AND slug IS NOT NULL AND (marca IS NULL OR marca='')"
        )->fetch_assoc()['total'];
        if ($marcasVazias > 0) {
            $atualizarMarca = $conn->prepare("UPDATE jogos SET marca=? WHERE slug=? AND (marca IS NULL OR marca='')");
            foreach ($catalogoCompra as $slug => $jogo) {
                $marca = (string) ($jogo['publicadora'] ?? '');
                if ($marca !== '') {
                    $atualizarMarca->bind_param('ss', $marca, $slug);
                    $atualizarMarca->execute();
                }
            }
        }
        $semeado = true;
        return;
    }

    $categoria = $conn->prepare('SELECT id_categoria FROM categorias WHERE nome=? LIMIT 1');
    $nomeCategoria = 'Jogos';
    $categoria->bind_param('s', $nomeCategoria);
    $categoria->execute();
    $linhaCategoria = $categoria->get_result()->fetch_assoc();
    if (!$linhaCategoria) {
        $inserirCategoria = $conn->prepare('INSERT INTO categorias (nome) VALUES (?)');
        $inserirCategoria->bind_param('s', $nomeCategoria);
        $inserirCategoria->execute();
        $idCategoria = (int) $conn->insert_id;
    } else {
        $idCategoria = (int) $linhaCategoria['id_categoria'];
    }

    $destacados = [];
    foreach ($catalogoPublico as $jogoPublico) {
        if (strcasecmp(trim((string) ($jogoPublico['categoria'] ?? '')), 'destaque') === 0) {
            $destacados[inventarioSlugCanonico((string) ($jogoPublico['id'] ?? ''))] = true;
        }
    }

    $buscar = $conn->prepare('SELECT id_jogo FROM jogos WHERE slug=? LIMIT 1');
    $inserir = $conn->prepare(
        'INSERT INTO jogos
        (id_categoria, nome, estoque, preco, imagem, favorito, slug, genero, descricao, plataformas,
         ativo, destaque, estoque_online, estoque_fisico, preco_online, preco_fisico, customizado, marca)
        VALUES (?, ?, ?, ?, ?, 0, ?, ?, ?, ?, 1, ?, 25, 25, ?, ?, 0, ?)'
    );

    foreach ($catalogoCompra as $slug => $jogo) {
        $buscar->bind_param('s', $slug);
        $buscar->execute();
        if ($buscar->get_result()->fetch_assoc()) {
            continue;
        }

        $precoFisico = (float) ($jogo['condicoes']['lacrado']['preco'] ?? $jogo['digital'] ?? 0);
        $precoOnline = (float) ($jogo['digital'] ?? $precoFisico);
        $estoqueTotal = 50;
        $nome = (string) ($jogo['titulo'] ?? $slug);
        $imagem = (string) ($jogo['imagem'] ?? '');
        $genero = (string) ($jogo['genero'] ?? '');
        $descricao = (string) ($jogo['sobre'] ?? '');
        $plataformas = implode(', ', $jogo['plataformas'] ?? []);
        $marca = (string) ($jogo['publicadora'] ?? '');
        $destaque = isset($destacados[$slug]) ? 1 : 0;
        $inserir->bind_param(
            'isidsssssidds',
            $idCategoria,
            $nome,
            $estoqueTotal,
            $precoFisico,
            $imagem,
            $slug,
            $genero,
            $descricao,
            $plataformas,
            $destaque,
            $precoOnline,
            $precoFisico,
            $marca
        );
        $inserir->execute();
    }

    $semeado = true;
}

function inventarioLinhas(mysqli $conn): array
{
    inventarioPreparar($conn);
    $resultado = $conn->query(
        'SELECT id_jogo, slug, nome, marca, genero, descricao, plataformas, estoque_online, estoque_fisico,
                preco_online, preco_fisico, imagem, ativo, destaque, customizado
         FROM jogos WHERE slug IS NOT NULL ORDER BY nome'
    );
    $linhas = [];
    while ($linha = $resultado->fetch_assoc()) {
        $linhas[$linha['slug']] = $linha;
    }
    return $linhas;
}

function inventarioBuscar(mysqli $conn, string $slug): ?array
{
    inventarioPreparar($conn);
    $consulta = $conn->prepare(
        'SELECT id_jogo, slug, nome, marca, genero, descricao, plataformas, estoque_online, estoque_fisico,
                preco_online, preco_fisico, imagem, ativo, destaque, customizado
         FROM jogos WHERE slug=? LIMIT 1'
    );
    $consulta->bind_param('s', $slug);
    $consulta->execute();
    $linha = $consulta->get_result()->fetch_assoc();
    return $linha ?: null;
}

function inventarioMesclarCatalogo(array $catalogo, mysqli $conn, bool $somenteDestaques = false): array
{
    inventarioSemear($conn);
    $linhas = inventarioLinhas($conn);
    $idsIncluidos = [];
    $resultado = [];

    foreach ($catalogo as $jogo) {
        $slug = inventarioSlugCanonico((string) ($jogo['id'] ?? ''));
        $linha = $linhas[$slug] ?? null;
        if ($linha && (int) $linha['ativo'] !== 1) {
            continue;
        }
        if ($linha) {
            $jogo['categoria'] = (int) $linha['destaque'] === 1 ? 'destaque' : '';
            $precos = array_filter([
                $linha['preco_online'] === null ? null : (float) $linha['preco_online'],
                $linha['preco_fisico'] === null ? null : (float) $linha['preco_fisico'],
            ], static fn ($preco): bool => $preco !== null && $preco > 0);
            if ($precos) {
                $jogo['preco'] = 'R$ ' . number_format(min($precos), 2, ',', '.');
            }
        }
        $resultado[] = $jogo;
        $idsIncluidos[$slug] = true;
    }

    foreach ($linhas as $slug => $linha) {
        $customizado = (int) $linha['customizado'] === 1;
        $destacado = (int) $linha['destaque'] === 1;
        if (
            (!$customizado && !$destacado)
            || ($customizado && $somenteDestaques && !$destacado)
            || (int) $linha['ativo'] !== 1
            || isset($idsIncluidos[$slug])
        ) {
            continue;
        }

        $precos = array_filter([
            $linha['preco_online'] === null ? null : (float) $linha['preco_online'],
            $linha['preco_fisico'] === null ? null : (float) $linha['preco_fisico'],
        ], static fn ($preco): bool => $preco !== null);
        $preco = $precos ? min($precos) : 0;
        $resultado[] = [
            'id' => $slug,
            'nome' => $linha['nome'],
            'generos' => $linha['genero'],
            'preco' => 'R$ ' . number_format($preco, 2, ',', '.'),
            'img' => trim((string) $linha['imagem']) !== '' ? $linha['imagem'] : 'imagens/logo.png',
            'dev' => $linha['marca'] ?: 'Abyss',
            'ano' => '—',
            'plataformas' => $linha['plataformas'],
            'sinopse' => $linha['descricao'],
            'categoria' => (int) $linha['destaque'] === 1 ? 'destaque' : '',
        ];
    }

    return $resultado;
}

function inventarioDadosCompra(array $jogo, array $linha): array
{
    $jogo['titulo'] = $linha['nome'];
    $jogo['publicadora'] = $linha['marca'] ?: ($jogo['publicadora'] ?? '');
    $imagemInventario = trim((string) $linha['imagem']);
    $jogo['imagem'] = $imagemInventario !== ''
        ? $imagemInventario
        : ($jogo['imagem'] ?? './imagens/logo.png');
    $jogo['genero'] = $linha['genero'];
    $jogo['plataformas'] = array_values(array_filter(array_map('trim', explode(',', $linha['plataformas']))));
    $jogo['estoque_digital'] = (int) $linha['estoque_online'];

    $precoFisico = $linha['preco_fisico'] === null ? null : (float) $linha['preco_fisico'];
    if (empty($jogo['condicoes'])) {
        if ($precoFisico !== null && $precoFisico > 0) {
            $jogo['condicoes'] = [
                'lacrado' => [
                    'label' => 'Lacrado',
                    'preco' => $precoFisico,
                    'estoque' => (int) $linha['estoque_fisico'],
                ],
            ];
        }
    } else {
        foreach ($jogo['condicoes'] as &$condicao) {
            $condicao['estoque'] = (int) $linha['estoque_fisico'];
        }
        unset($condicao);
        if ($precoFisico !== null && isset($jogo['condicoes']['lacrado'])) {
            $jogo['condicoes']['lacrado']['preco'] = $precoFisico;
        }
    }

    if ($linha['preco_online'] !== null) {
        $jogo['digital'] = (float) $linha['preco_online'];
    } elseif ((int) $linha['customizado'] === 1 || !isset($jogo['digital'])) {
        $jogo['digital'] = 0;
    }

    return $jogo;
}

function inventarioGerarSlug(string $texto): string
{
    $textoAscii = function_exists('iconv') ? iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $texto) : false;
    $textoAscii = $textoAscii === false ? $texto : $textoAscii;
    $slug = strtolower((string) preg_replace('/[^a-z0-9]+/i', '-', $textoAscii));
    return trim($slug, '-');
}
