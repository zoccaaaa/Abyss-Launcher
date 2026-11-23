<?php
require __DIR__ . '/config.php';

// Tela "Minha Biblioteca": lê as compras gravadas em data/biblioteca.json (pelo projeto do jogo)
$arqBiblioteca = __DIR__ . '/data/biblioteca.json';
$lista = is_file($arqBiblioteca) ? json_decode(file_get_contents($arqBiblioteca), true) : [];
if (!is_array($lista)) $lista = [];

$e     = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$moeda = fn($v) => 'R$ ' . number_format((float)$v, 2, ',', '.');

// Ordenação (links, sem JavaScript)
$ordens = ['recentes' => 'Mais recentes', 'nome' => 'A–Z', 'valor' => 'Maior valor'];
$ordem  = $_GET['ordem'] ?? 'recentes';
if (!isset($ordens[$ordem])) $ordem = 'recentes';

$meus = array_reverse($lista, true);   // mais recentes primeiro
if ($ordem === 'nome')  uasort($meus, fn($a, $b) => strcasecmp($a['titulo'] ?? '', $b['titulo'] ?? ''));
if ($ordem === 'valor') uasort($meus, fn($a, $b) => ($b['preco'] ?? 0) <=> ($a['preco'] ?? 0));

$totalJogos = count($meus);
$investido  = array_sum(array_column($meus, 'preco'));
$novoId     = $_GET['comprado'] ?? '';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Minha Biblioteca</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="css/biblioteca.css">
<link rel="stylesheet" href="css/header.css">
<link rel="stylesheet" href="css/footer.css">
</head>
<body>
<?php include __DIR__ . "/view/header.php"; ?>

<section class="lib-hero">
  <div>
    <h1>Minha<br>Biblioteca</h1>
    <p>Seus jogos, suas conquistas.</p>
  </div>
  <div class="lib-stats">
    <div><strong><?= $totalJogos ?></strong><span>Jogos</span></div>
    <div><strong>0</strong><span>Conquistas</span></div>
    <div><strong>0%</strong><span>Concluído</span></div>
    <div><strong><?= $investido > 0 ? $e($moeda($investido)) : '—' ?></strong><span>Investido</span></div>
  </div>
</section>

<main class="lib-wrap">
  <?php if ($novoId !== '' && isset($meus[$novoId])): ?>
    <p class="lib-aviso"><strong><?= $e($meus[$novoId]['titulo'] ?? '') ?></strong> foi adicionado à sua biblioteca.</p>
  <?php endif; ?>

  <?php if ($totalJogos): ?>
    <div class="bib-barra">
      <h2>Jogos comprados <small><?= $totalJogos ?> <?= $totalJogos === 1 ? 'jogo' : 'jogos' ?></small></h2>
      <nav class="bib-ordem" aria-label="Ordenar">
        <?php foreach ($ordens as $chave => $rotulo): ?>
          <a href="?ordem=<?= $chave ?>" class="<?= $chave === $ordem ? 'on' : '' ?>"><?= $e($rotulo) ?></a>
        <?php endforeach; ?>
      </nav>
    </div>

    <div class="bib-grid">
      <?php foreach ($meus as $gid => $reg):
        $url  = $URL_JOGO . '?id=' . urlencode((string)$gid);
        $novo = (string)$gid === $novoId;
        $tag  = ($reg['tipo'] ?? '') === 'fisico' ? 'Mídia física' . (!empty($reg['condicao']) ? ' · ' . $reg['condicao'] : '') : 'Versão digital';
        $data = !empty($reg['data']) ? date('d/m/Y', strtotime($reg['data'])) : '';
      ?>
        <article class="bib-card<?= $novo ? ' novo' : '' ?>">
          <a class="bib-capa" href="<?= $e($url) ?>" aria-label="Abrir <?= $e($reg['titulo'] ?? '') ?>">
            <img src="<?= $e($DIR_JOGO . trim($reg['imagem'] ?? '')) ?>" alt="<?= $e($reg['titulo'] ?? '') ?>">
            <span class="bib-tipo"><?= $e($tag) ?></span>
            <?php if ($novo): ?><span class="bib-novo">Novo</span><?php endif; ?>
          </a>
          <div class="bib-corpo">
            <h3 class="bib-nome"><a href="<?= $e($url) ?>"><?= $e($reg['titulo'] ?? '') ?></a></h3>
            <?php if (!empty($reg['genero'])): ?><p class="bib-genero"><?= $e($reg['genero']) ?></p><?php endif; ?>
            <?php if (!empty($reg['plataformas'])): ?>
              <p class="bib-plat"><?php foreach (explode(', ', $reg['plataformas']) as $plat): ?><span><?= $e($plat) ?></span><?php endforeach; ?></p>
            <?php endif; ?>
            <div class="bib-rodape">
              <div class="bib-preco">
                <?php if ($data): ?><small>Comprado em <?= $e($data) ?></small><?php endif; ?>
                <?php if (isset($reg['preco'])): ?><strong><?= $e($moeda($reg['preco'])) ?></strong><?php endif; ?>
              </div>
              <a class="bib-ver" href="<?= $e($url) ?>">Ver jogo</a>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>

  <?php else: ?>
    <div class="bib-vazio">
      <div class="bib-vazio-icone">🎮</div>
      <h2>Sua biblioteca está vazia</h2>
      <p>Quando você comprar um jogo, ele aparece aqui.</p>
      <a class="bib-ver" href="<?= $e($URL_HOME) ?>">Explorar o catálogo</a>
    </div>
  <?php endif; ?>
</main>

<?php include __DIR__ . "/view/footer.php"; ?>
</body>
</html>
