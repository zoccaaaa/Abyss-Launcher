<?php
$catalogoCompra = require __DIR__ . '/data/jogos_compra.php';
$id = is_string($_GET['id'] ?? null) ? $_GET['id'] : '';
$tipo = ($_GET['tipo'] ?? 'fisico') === 'digital' ? 'digital' : 'fisico';
$cond = is_string($_GET['cond'] ?? null) ? $_GET['cond'] : 'lacrado';
$compraConfigurada = isset($catalogoCompra[$id]);

if ($compraConfigurada) {
    $jogo = $catalogoCompra[$id];
} else {
    $catalogoPrincipal = (static function (): array {
        include __DIR__ . '/data/jogos.php';
        return isset($jogos) && is_array($jogos) ? $jogos : [];
    })();
    $registro = null;
    foreach ($catalogoPrincipal as $item) {
        if (($item['id'] ?? '') === $id) {
            $registro = $item;
            break;
        }
    }

    if ($registro === null) {
        http_response_code(404);
        exit('Jogo não encontrado.');
    }

    $textoPreco = (string) ($registro['preco'] ?? '');
    $valorPreco = null;
    if (preg_match('/([0-9.]+,[0-9]{2})/', $textoPreco, $matchPreco)) {
        $valorPreco = (float) str_replace(',', '.', str_replace('.', '', $matchPreco[1]));
    }
    $jogo = [
        'titulo' => (string) ($registro['nome'] ?? ''),
        'imagem' => (string) ($registro['img'] ?? ''),
        'lancamento' => (string) ($registro['ano'] ?? 'Não informado'),
        'publicadora' => (string) ($registro['dev'] ?? 'Não informado'),
        'sobre' => (string) ($registro['sinopse'] ?? 'Mais informações em breve.'),
        'classificacao' => 'Não informado',
        'plataformas' => preg_split('/\s*(?:\x{2022}|\x{00B7})\s*/u', (string) ($registro['plataformas'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [],
        'genero' => (string) ($registro['generos'] ?? 'Não informado'),
        'idioma' => 'Não informado',
        'formatos' => 'Opções de compra ainda não cadastradas.',
    ];
}

if (!isset($jogo['condicoes'][$cond])) $cond = 'lacrado';
$condicao = $jogo['condicoes'][$cond] ?? ['preco' => $valorPreco ?? null, 'estoque' => 0];
$plataformas = is_array($jogo['plataformas'] ?? null) ? $jogo['plataformas'] : [];
$video = !empty($jogo['video']) && is_file(__DIR__ . '/' . $jogo['video']) ? $jogo['video'] : null;
$escapar = static fn($valor) => htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
$preco = static fn($valor) => $valor === null ? 'Preço não informado' : 'R$ ' . number_format((float) $valor, 2, ',', '.');
$url = static fn(array $parametros) => 'compra.php?' . http_build_query(array_merge(['id' => $id, 'tipo' => $tipo, 'cond' => $cond], $parametros));
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= $escapar($jogo['titulo']) ?> | Abyss</title>
<link rel="stylesheet" href="css/jogos.css">
<link rel="stylesheet" href="css/header.css">
<link rel="stylesheet" href="css/footer.css">
</head>
<body>
<?php include __DIR__ . '/view/header.php'; ?>

<div class="banner" style="background-image:url('<?= $escapar($jogo['imagem'] ?? '') ?>')">
  <div class="bar">
    <div>
      <strong><?= $compraConfigurada ? 'Mídia física ' . ($cond === 'lacrado' ? 'lacrada' : 'seminova') : 'Detalhes do jogo' ?></strong><br>
      <small><?= $compraConfigurada ? 'Em estoque (' . (int) $condicao['estoque'] . ' un.)' : 'Produto do catálogo Abyss' ?></small>
    </div>
    <?php if ($compraConfigurada): ?>
      <div class="tabs">
        <a href="<?= $escapar($url(['tipo' => 'fisico'])) ?>" class="<?= $tipo === 'fisico' ? 'on' : '' ?>">Mídia física</a>
        <a href="<?= $escapar($url(['tipo' => 'digital'])) ?>" class="<?= $tipo === 'digital' ? 'on' : '' ?>">Versão digital</a>
      </div>
    <?php endif; ?>
  </div>
</div>

<div class="wrap">
  <main>
    <div class="card">
      <strong>Lançado em <?= $escapar($jogo['lancamento'] ?? 'Não informado') ?></strong><br>
      <strong>Publicado por <?= $escapar($jogo['publicadora'] ?? 'Não informado') ?></strong>
    </div>

    <?php if ($video): ?>
      <video class="cover" controls playsinline preload="metadata" poster="<?= $escapar($jogo['imagem']) ?>">
        <source src="<?= $escapar($video) ?>" type="video/mp4">
        Seu navegador não suporta vídeo.
      </video>
    <?php else: ?>
      <img class="cover" src="<?= $escapar($jogo['imagem'] ?? '') ?>" alt="<?= $escapar($jogo['titulo']) ?>">
    <?php endif; ?>

    <div class="card">
      <h3>Sobre o jogo</h3>
      <p><?= $escapar($jogo['sobre'] ?? 'Mais informações em breve.') ?></p>
      <p>Classificação: <?= $escapar($jogo['classificacao'] ?? 'Não informado') ?></p>
    </div>

    <div class="card">
      <h3>Ficha do produto</h3>
      <dl>
        <dt>Plataformas</dt><dd><?= $escapar(implode(', ', $plataformas)) ?></dd>
        <dt>Gênero</dt><dd><?= $escapar($jogo['genero'] ?? 'Não informado') ?></dd>
        <dt>Idioma</dt><dd><?= $escapar($jogo['idioma'] ?? 'Não informado') ?></dd>
        <dt>Formatos</dt><dd><?= $escapar($jogo['formatos'] ?? 'Não informado') ?></dd>
      </dl>
    </div>
  </main>

  <aside>
    <div class="card">
      <?php if ($compraConfigurada): ?>
        <p>Plataforma<br>
          <?php foreach ($plataformas as $plataforma): ?><span class="tag"><?= $escapar($plataforma) ?></span><?php endforeach; ?>
        </p>
        <?php if ($tipo === 'fisico'): ?>
          <p>Condição</p>
          <div class="cond">
            <?php foreach ($jogo['condicoes'] as $chave => $opcao): ?>
              <a href="<?= $escapar($url(['cond' => $chave])) ?>" class="<?= $chave === $cond ? 'on' : '' ?>">
                <?= $escapar($opcao['label']) ?><br><small><?= $preco($opcao['preco']) ?></small>
              </a>
            <?php endforeach; ?>
          </div>
          <div class="preco"><?= $preco($condicao['preco']) ?></div>
          <small>Em estoque (<?= (int) $condicao['estoque'] ?> un.)</small>
          <a class="btn" href="./Carrinho-nv.php">Comprar físico</a>
        <?php else: ?>
          <div class="preco"><?= $preco($jogo['digital']) ?></div>
          <small>Entrega imediata por código digital</small>
          <a class="btn" href="./Carrinho-nv.php">Comprar digital</a>
        <?php endif; ?>
      <?php else: ?>
        <h3>Compra indisponível</h3>
        <p>As opções de compra deste jogo ainda não foram cadastradas.</p>
        <div class="preco"><?= $preco($valorPreco ?? null) ?></div>
        <a class="btn" href="./catalogo.php#catalogo">Voltar ao catálogo</a>
      <?php endif; ?>
    </div>
  </aside>
</div>

<?php include __DIR__ . '/view/footer.php'; ?>
</body>
</html>
