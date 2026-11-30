<?php
require __DIR__ . '/config.php';
require __DIR__ . '/data/auth.php';
require __DIR__ . '/db.php';
$URL_HOME = './catalogo.php';
$URL_JOGO = './compra.php';
$DIR_JOGO = './';

$e     = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$moeda = fn($v) => 'R$ ' . number_format((float)$v, 2, ',', '.');


$ordens = ['recentes' => 'Mais recentes', 'nome' => 'A–Z', 'preco' => 'Menor preço'];
$ordem  = $_GET['ordem'] ?? 'recentes';
if (!isset($ordens[$ordem])) $ordem = 'recentes';

$itens = [];
$erroBanco = '';
try {
  if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remover'])) {
    $idRemover = (string) $_POST['remover'];
    alterarFavoritos(static function (array $favoritos) use ($idRemover): array {
      $favoritos = array_values(array_filter($favoritos, static fn ($favorito) => ($favorito['jogo_id'] ?? '') !== $idRemover));
      return ['itens' => $favoritos];
    });
    header('Location: ./favoritos.php?ordem=' . urlencode($ordem));
    exit;
  }

  $itens = lerFavoritos();
  usort($itens, static function (array $a, array $b) use ($ordem): int {
    if ($ordem === 'nome') return strcasecmp((string) ($a['titulo'] ?? ''), (string) ($b['titulo'] ?? ''));
    if ($ordem === 'preco') {
      $precoA = $a['preco'] ?? null;
      $precoB = $b['preco'] ?? null;
      if ($precoA === null) return $precoB === null ? 0 : 1;
      if ($precoB === null) return -1;
      return (float) $precoA <=> (float) $precoB;
    }
    return strcmp((string) ($b['criado_em'] ?? ''), (string) ($a['criado_em'] ?? ''));
  });
} catch (Throwable $erro) {
  $erroBanco = 'Não foi possível carregar os favoritos. Verifique se a pasta data/ permite leitura e gravação.';
}

$total  = count($itens);
$precos = array_filter(array_column($itens, 'preco'), fn($p) => $p !== null);
$menor  = $precos ? min($precos) : null;
$soma   = $precos ? array_sum($precos) : null;
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Meus Favoritos</title>
<link rel="icon" type="image/png" href="./imagens/logo.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="css/favoritos.css">
<link rel="stylesheet" href="css/header.css">
<link rel="stylesheet" href="css/footer.css">
</head>
<body>
<?php include __DIR__ . "/view/header.php"; ?>

<section class="fav-hero">
  <div>
    <h1>Meus<br>Favoritos</h1>
    <p>Os jogos que você quer por perto.</p>
  </div>
  <div class="fav-stats">
    <div><strong><?= $total ?></strong><span>Favoritos</span></div>
    <div><strong><?= $menor !== null ? $e($moeda($menor)) : '—' ?></strong><span>Menor preço</span></div>
    <div><strong><?= $soma !== null ? $e($moeda($soma)) : '—' ?></strong><span>Valor somado</span></div>
  </div>
</section>

<main class="fav-wrap">
  <?php if ($erroBanco): ?>
    <p class="fav-erro"><?= $e($erroBanco) ?></p>

  <?php elseif ($total): ?>
    <div class="fav-barra">
      <h2>Jogos favoritados <small><?= $total ?> <?= $total === 1 ? 'jogo' : 'jogos' ?></small></h2>
      <nav class="fav-ordem" aria-label="Ordenar">
        <?php foreach ($ordens as $chave => $rotulo): ?>
          <a href="?ordem=<?= $chave ?>" class="<?= $chave === $ordem ? 'on' : '' ?>"><?= $e($rotulo) ?></a>
        <?php endforeach; ?>
      </nav>
    </div>

    <div class="fav-grid">
      <?php foreach ($itens as $fav): $url = $URL_JOGO . '?id=' . urlencode($fav['jogo_id']); ?>
        <article class="fav-card">
          <a class="fav-capa" href="<?= $e($url) ?>" aria-label="Abrir <?= $e($fav['titulo']) ?>">
            <img src="<?= $e($DIR_JOGO . $fav['imagem']) ?>" alt="<?= $e($fav['titulo']) ?>">
          </a>
          <form method="post" class="fav-remover">
            <button type="submit" name="remover" value="<?= $e($fav['jogo_id']) ?>" class="fav-x" title="Tirar dos favoritos">♥</button>
          </form>
          <div class="fav-corpo">
            <h3 class="fav-nome"><a href="<?= $e($url) ?>"><?= $e($fav['titulo']) ?></a></h3>
            <?php if (!empty($fav['genero'])): ?><p class="fav-genero"><?= $e($fav['genero']) ?></p><?php endif; ?>
            <?php if (!empty($fav['plataformas'])): ?>
              <p class="fav-plat"><?php foreach (explode(', ', $fav['plataformas']) as $plat): ?><span><?= $e($plat) ?></span><?php endforeach; ?></p>
            <?php endif; ?>
            <div class="fav-rodape">
              <div class="fav-preco">
                <?php if ($fav['preco'] !== null): ?><small>A partir de</small><strong><?= $e($moeda($fav['preco'])) ?></strong><?php else: ?><small>Em breve</small><?php endif; ?>
              </div>
              <a class="fav-ver" href="<?= $e($url) ?>">Ver jogo</a>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>

  <?php else: ?>
    <div class="fav-vazio">
      <div class="fav-vazio-icone">♥</div>
      <h2>Nenhum favorito ainda</h2>
      <p>Abra um jogo e clique em “Favoritar” para guardá-lo aqui.</p>
      <a class="fav-ver" href="<?= $e($URL_HOME) ?>">Explorar o catálogo</a>
    </div>
  <?php endif; ?>
</main>

<?php include __DIR__ . "/view/footer.php"; ?>
</body>
</html>
