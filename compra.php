<?php
require __DIR__ . '/config.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
require_once __DIR__ . '/data/conexao.php';
require_once __DIR__ . '/data/inventario.php';
require_once __DIR__ . '/data/carrinho.php';
require_once __DIR__ . '/db.php';
inventarioSemear($conn);


foreach (['id', 'tipo', 'cond', 'plat'] as $campo) {
  if (!isset($_GET[$campo]) && isset($_POST[$campo])) $_GET[$campo] = $_POST[$campo];
}
if (isset($_POST['plat'])) $_GET['plat'] = $_POST['plat'];
$jogos = require __DIR__ . '/jogos.php';
$idRecebido = is_string($_GET['id'] ?? null) ? $_GET['id'] : 'peak';
$id = inventarioSlugCanonico($idRecebido);
$tipo = is_string($_GET['tipo'] ?? null) ? $_GET['tipo'] : 'fisico';
$cond = is_string($_GET['cond'] ?? null) ? $_GET['cond'] : 'lacrado';

$linhaInventario = inventarioBuscar($conn, $id);
if (!$linhaInventario || (int) $linhaInventario['ativo'] !== 1) {
  http_response_code(404);
  exit('Jogo não encontrado');
}
$jogoBase = $jogos[$id] ?? [
  'titulo' => $linhaInventario['nome'],
  'imagem' => $linhaInventario['imagem'],
  'video' => '',
  'lancamento' => 'Em breve',
  'publicadora' => 'Abyss',
  'sobre' => $linhaInventario['descricao'],
  'classificacao' => 'Livre',
  'plataformas' => [],
  'genero' => $linhaInventario['genero'],
  'idioma' => 'Português',
  'formatos' => 'Mídia física e código digital',
  'condicoes' => [],
];
$j = inventarioDadosCompra($jogoBase, $linhaInventario);

$temFisico  = !empty($j['condicoes']);
$temDigitalConfigurada = isset($j['digital']) && (float) $j['digital'] > 0;
$temDigital = $temDigitalConfigurada && (int) ($j['estoque_digital'] ?? 0) > 0;
if ((int) $linhaInventario['customizado'] === 1) {
  $formatosDisponiveis = [];
  if ($temFisico) {
    $formatosDisponiveis[] = 'Mídia física';
  }
  if ($temDigitalConfigurada) {
    $formatosDisponiveis[] = 'Código digital';
  }
  $j['formatos'] = implode(' e ', $formatosDisponiveis);
}

if (!$temFisico) $tipo = 'digital';
if ($temFisico && !isset($j['condicoes'][$cond])) $cond = array_key_first($j['condicoes']);
$c = $temFisico ? $j['condicoes'][$cond] : null;

$listaPlat = $j['plataformas'] ?? [];
$plat = $_GET['plat'] ?? '';
if (!in_array($plat, $listaPlat, true)) $plat = $listaPlat[0] ?? 'PC';

$e     = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$preco = fn($v) => 'R$ ' . number_format((float)$v, 2, ',', '.');
$url   = fn(array $p) => '?' . http_build_query(array_merge(['id'=>$id,'tipo'=>$tipo,'cond'=>$cond,'plat'=>$plat], $p));
$mensagemFavorito = $_SESSION['mensagem_favorito'] ?? '';
unset($_SESSION['mensagem_favorito']);



if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['carrinho']) || isset($_POST['comprar']))) {
  $podeAdicionar = ($tipo === 'fisico' && $c) || ($tipo === 'digital' && $temDigital);
  if ($podeAdicionar) {
    if (!is_array($_SESSION['carrinho'] ?? null)) {
      $_SESSION['carrinho'] = [];
    }
    unset($_SESSION['pedido_sucesso']);
    $itemCarrinho = [
      'id' => $id,
      'titulo' => $j['titulo'],
      'imagem' => trim($j['imagem']),
      'tipo' => $tipo,
      'condicao' => $tipo === 'fisico' ? $c['label'] : null,
      'plataforma' => $plat,
      'preco' => $tipo === 'fisico' ? $c['preco'] : $j['digital'],
    ];
    $estoqueDisponivel = $tipo === 'fisico'
      ? (int) ($c['estoque'] ?? 0)
      : (int) ($j['estoque_digital'] ?? 0);
    [$adicionado, $mensagem] = carrinhoAdicionar($_SESSION['carrinho'], $itemCarrinho, $estoqueDisponivel);
    $_SESSION['carrinho_mensagem'] = $mensagem;

    if (isset($_POST['comprar']) && $adicionado) {
      header('Location: ./finalizar.php');
    } else {
      header('Location: ./Carrinho-nv.php');
    }
  } else {
    $_SESSION['carrinho_mensagem'] = 'Este formato está sem estoque no momento.';
    header('Location: ' . $url([]));
  }
  exit;
}


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['favoritar'])) {
  if (empty($_SESSION['usuario_id'])) {
    if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch') {
      http_response_code(401);
      header('Content-Type: application/json; charset=utf-8');
      echo json_encode(['erro' => 'Você precisa fazer login para acessar esse recurso.'], JSON_UNESCAPED_UNICODE);
      exit;
    }
    header('Location: ./nao-logado.php?destino=compra.php');
    exit;
  }

  try {
    $foiAdicionado = alterarFavoritos(static function (array $favoritos) use ($id, $j): array {
      $ja = false;
      $restantes = [];
      foreach ($favoritos as $favorito) {
        if (!is_array($favorito)) {
          continue;
        }
        $idFavorito = (string) ($favorito['jogo_id'] ?? '');
        if ($idFavorito !== '' && inventarioSlugCanonico($idFavorito) === $id) {
          $ja = true;
          continue;
        }
        $restantes[] = $favorito;
      }

      if ($ja) {
        return ['itens' => $restantes, 'resultado' => false];
      }

      $precosJogo = array_column($j['condicoes'] ?? [], 'preco');
      if (isset($j['digital'])) $precosJogo[] = $j['digital'];
      $restantes[] = [
        'jogo_id' => $id,
        'titulo' => $j['titulo'],
        'imagem' => trim($j['imagem']),
        'criado_em' => date('c'),
        'genero' => $j['genero'] ?? '',
        'plataformas' => implode(', ', $j['plataformas'] ?? []),
        'preco' => $precosJogo ? min($precosJogo) : null,
      ];
      return ['itens' => $restantes, 'resultado' => true];
    });
    $_SESSION['mensagem_favorito'] = $foiAdicionado
      ? 'Jogo adicionado aos favoritos.'
      : 'Jogo removido dos favoritos.';
  } catch (RuntimeException $erro) {
    error_log('Falha ao atualizar favoritos: ' . $erro->getMessage());
    $_SESSION['mensagem_favorito'] = 'Não foi possível atualizar os favoritos. Tente novamente.';
  }
  $destino = $url([]);
  if (($_POST['retorno'] ?? '') === 'home') {
    $ancoraRecebida = is_string($_POST['ancora'] ?? null) ? $_POST['ancora'] : '';
    $ancora = preg_match('/^jogo-\d+$/', $ancoraRecebida) ? '#' . $ancoraRecebida : '';
    $destino = $URL_HOME . $ancora;
  }
  header('Location: ' . $destino);
  exit;
}

$ehFavorito = false;
foreach (lerFavoritos() as $favorito) {
  if (is_array($favorito) && inventarioSlugCanonico((string) ($favorito['jogo_id'] ?? '')) === $id) {
    $ehFavorito = true;
    break;
  }
}

$arqComentarios = __DIR__ . '/data/comentarios.json';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['comentar'])) {
  $nome  = mb_substr(trim($_POST['usuario'] ?? ''), 0, 60);
  $texto = mb_substr(trim($_POST['texto'] ?? ''), 0, 1000);
  $nota  = max(1, min(5, (int)($_POST['nota'] ?? 5)));

  if ($nome !== '' && $texto !== '') {
    $fp = fopen($arqComentarios, 'c+');
    if ($fp && flock($fp, LOCK_EX)) {
      $todos = json_decode(stream_get_contents($fp), true);
      if (!is_array($todos)) $todos = [];
      $todos[$id][] = ['usuario' => $nome, 'nota' => $nota, 'texto' => $texto, 'data' => date('Y-m-d H:i:s')];
      ftruncate($fp, 0);
      rewind($fp);
      fwrite($fp, json_encode($todos, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
      fflush($fp);
      flock($fp, LOCK_UN);
    }
    if ($fp) fclose($fp);
  }
  header('Location: ' . $url([]) . '#comentarios');
  exit;
}

$todosComentarios = is_file($arqComentarios) ? json_decode(file_get_contents($arqComentarios), true) : [];
$comentarios = array_reverse($todosComentarios[$id] ?? []);
$totalCom    = count($comentarios);
$mediaCom    = $totalCom ? array_sum(array_column($comentarios, 'nota')) / $totalCom : 0;


$mostraMidia = $tipo === 'fisico' && $c;
$capaCss     = "url('" . str_replace("'", '%27', trim($j['imagem'])) . "')";

$mapaPlat = [
  'Switch 2'        => ['SWITCH 2', 'Nintendo Switch 2'],
  'PS4'             => ['PS4', 'PlayStation 4'],
  'PS5'             => ['PS5', 'PlayStation 5'],
  'Xbox One'        => ['XBOX ONE', 'Xbox One'],
  'Xbox Series X|S' => ['XBOX', 'Series X|S'],
  'Switch'          => ['SWITCH', 'Nintendo Switch'],
];
$mapaPlatJs = [];
foreach ($listaPlat as $pp) $mapaPlatJs[$pp] = $mapaPlat[$pp] ?? [$pp, $pp === 'PC' ? 'DVD-ROM' : $pp];
$plat1    = $plat;
[$platCurto, $platLongo] = $mapaPlat[$plat1] ?? [$plat1, $plat1 === 'PC' ? 'DVD-ROM' : $plat1];

$classif = trim($j['classificacao'] ?? '');
$clsTxt  = stripos($classif, 'livre') !== false ? 'L' : (preg_match('/\d+/', $classif, $m) ? $m[0] : 'L');


$montarMidia = function (string $vista) use ($e, $j, $capaCss, $platCurto, $platLongo, $clsTxt) {
  ob_start(); ?>
  <div class="midia midia--<?= $vista ?>">
    <div class="midia__caixa">
      <div class="midia__topo"><b><?= $e($platCurto) ?></b><small><?= $e($platLongo) ?></small></div>
      <div class="midia__capa" style="background-image:<?= $e($capaCss) ?>"><span class="midia__cls midia__cls--<?= $e($clsTxt) ?>"><?= $e($clsTxt) ?></span></div>
    </div>
    <div class="midia__disco" style="background-image:<?= $e($capaCss) ?>">
      <span class="midia__plat"><?= $e($platCurto) ?></span>
      <strong class="midia__nome"><?= $e($j['titulo']) ?></strong>
      <span class="midia__ed">EDIÇÃO PADRÃO</span>
    </div>
  </div>
  <?php return ob_get_clean();
};
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= $e($j['titulo']) ?></title>
<link rel="icon" type="image/png" href="./imagens/logo.png">
<link rel="stylesheet" href="css/jogos.css">
<link rel="stylesheet" href="css/header.css">
<link rel="stylesheet" href="css/footer.css">
</head>
<body>
<?php include __DIR__ . "/view/header.php"; ?>

<div class="banner<?= $mostraMidia ? ' banner--fisico' : '' ?>"<?php if (!$mostraMidia): ?> style="background-image:url('<?= $e($j['imagem']) ?>')"<?php endif; ?>>
  <?php if ($mostraMidia): ?>
    <div class="midia-vista">
      <div class="midia-lista">
        <label class="thumb"><input type="radio" name="vista" id="vista-ambos" checked><?= $montarMidia('ambos') ?><span>Caixa e disco</span></label>
        <label class="thumb"><input type="radio" name="vista" id="vista-caixa"><?= $montarMidia('caixa') ?><span>Caixa</span></label>
        <label class="thumb"><input type="radio" name="vista" id="vista-disco"><?= $montarMidia('disco') ?><span>Disco</span></label>
      </div>
      <div class="midia-centro">
        <div class="palco palco--ambos" role="img" aria-label="Caixa e disco de <?= $e($j['titulo']) ?>"><?= $montarMidia('ambos') ?></div>
        <div class="palco palco--caixa" role="img" aria-label="Caixa de <?= $e($j['titulo']) ?>"><?= $montarMidia('caixa') ?></div>
        <div class="palco palco--disco" role="img" aria-label="Disco de <?= $e($j['titulo']) ?>"><?= $montarMidia('disco') ?></div>
        <p class="midia-legenda">Imagem ilustrativa do material físico</p>
      </div>
    </div>
  <?php endif; ?>
  <div class="bar">
    <div>
      <?php if ($tipo === 'fisico' && $c): ?>
        <strong>Mídia física <?= $cond === 'lacrado' ? 'lacrado' : 'seminovo' ?></strong><br>
        <small>Em estoque (<?= (int)$c['estoque'] ?> un.)</small>
      <?php else: ?>
        <strong>Versão digital</strong><br>
        <small><?= $temDigital ? 'Entrega imediata por código digital' : 'Em breve' ?></small>
      <?php endif; ?>
    </div>
    <div class="tabs">
      <?php if ($temFisico): ?>
        <a href="<?= $url(['tipo'=>'fisico']) ?>" class="<?= $tipo==='fisico'?'on':'' ?>">Mídia física</a>
      <?php endif; ?>
      <a href="<?= $url(['tipo'=>'digital']) ?>" class="<?= $tipo==='digital'?'on':'' ?>">Versão digital</a>
    </div>
  </div>
</div>

<div class="wrap">
  <main>
    <div class="card">
      <strong>Lançado em <?= $e($j['lancamento']) ?></strong><br>
      <strong>Publicado por <?= $e($j['publicadora']) ?></strong>
    </div>

    <?php if (!empty($j['video'])): ?>
      <video class="cover" controls playsinline preload="metadata" poster="<?= $e($j['imagem']) ?>">
        <source src="<?= $e($j['video']) ?>" type="video/mp4">
        Seu navegador não suporta vídeo.
      </video>
    <?php else: ?>
      <img class="cover" src="<?= $e($j['imagem']) ?>" alt="<?= $e($j['titulo']) ?>">
    <?php endif; ?>

    <div class="card">
      <h3>Sobre o jogo</h3>
      <p><?= $e($j['sobre']) ?></p>
      <p>Classificação: <?= $e($j['classificacao']) ?></p>
    </div>

    <div class="card">
      <h3>Ficha do produto</h3>
      <dl>
        <dt>Plataformas</dt><dd><?= $e(implode(', ', $j['plataformas'])) ?></dd>
        <dt>Gênero</dt><dd><?= $e($j['genero']) ?></dd>
        <dt>Idioma</dt><dd><?= $e($j['idioma']) ?></dd>
        <dt>Formatos</dt><dd><?= $e($j['formatos']) ?></dd>
      </dl>
    </div>

    <div class="card comentarios" id="comentarios">
      <div class="com-topo">
        <h3>Comentários</h3>
        <span class="com-media">
          <?php if ($totalCom): ?>
            Nota <strong class="nota-media"><?= number_format($mediaCom, 1, ',', '') ?></strong>/5 · <?= $totalCom ?> <?= $totalCom === 1 ? 'avaliação' : 'avaliações' ?>
          <?php else: ?>
            Sem avaliações
          <?php endif; ?>
        </span>
      </div>

      <form method="post" action="<?= $e($url([])) ?>#comentarios" class="com-form">
        <div class="com-linha">
          <input type="text" name="usuario" placeholder="Seu nome" maxlength="60" required>
          <select name="nota" aria-label="Nota">
            <?php for ($i = 5; $i >= 1; $i--): ?>
              <option value="<?= $i ?>">Nota <?= $i ?></option>
            <?php endfor; ?>
          </select>
        </div>
        <textarea name="texto" placeholder="O que você achou do jogo?" rows="3" maxlength="1000" required></textarea>
        <button type="submit" name="comentar" value="1">Publicar</button>
      </form>

      <?php foreach ($comentarios as $com): ?>
        <article class="com-item">
          <div class="com-cab">
            <strong><?= $e($com['usuario']) ?></strong>
            <span class="nota"><?= (int)$com['nota'] ?>/5</span>
            <time><?= $e(date('d/m/Y', strtotime($com['data']))) ?></time>
          </div>
          <p><?= nl2br($e($com['texto'])) ?></p>
        </article>
      <?php endforeach; ?>

      <?php if (!$totalCom): ?>
        <p class="com-vazio">Ainda não há comentários. Seja o primeiro!</p>
      <?php endif; ?>
    </div>
  </main>

  <aside>
    <div class="card">
      <?php if (($_GET['comprado'] ?? '') === 'ok'): ?>
        <p class="aviso-carrinho" role="status">Compra realizada! <a href="<?= $e($URL_BIBLIOTECA) ?>">Ver na biblioteca</a></p>
      <?php endif; ?>
      <?php if (($_GET['carrinho'] ?? '') === 'ok'): ?>
        <p class="aviso-carrinho" role="status">Adicionado ao carrinho. <a href="./Carrinho-nv.php">Ver carrinho</a></p>
      <?php endif; ?>
      <?php if ($mensagemFavorito !== ''): ?>
        <p class="aviso-carrinho" role="status"><?= $e($mensagemFavorito) ?></p>
      <?php endif; ?>
      <form method="post" action="<?= $e($url([])) ?>"><input type="hidden" name="plat" value="<?= $e($plat) ?>" class="js-plat">
        <button type="submit" name="favoritar" value="1" class="fav<?= $ehFavorito ? ' on' : '' ?>"><?= $ehFavorito ? '♥ Nos favoritos' : '♡ Favoritar' ?></button>
      </form>

      <p>Plataforma<br>
        <?php foreach ($j['plataformas'] as $p): ?><a href="<?= $e($url(['plat'=>$p])) ?>" class="tag<?= $p === $plat ? ' on' : '' ?>" data-plat="<?= $e($p) ?>"<?= $p === $plat ? ' aria-current="true"' : '' ?>><?= $e($p) ?></a><?php endforeach; ?>
      </p>

      <?php if ($tipo === 'fisico' && $c): ?>
        <p>Condição</p>
        <div class="cond">
          <?php foreach ($j['condicoes'] as $k => $o): ?>
            <a href="<?= $url(['cond'=>$k]) ?>" class="<?= $k===$cond?'on':'' ?>">
              <?= $e($o['label']) ?><br><small><?= $preco($o['preco']) ?></small>
            </a>
          <?php endforeach; ?>
        </div>
        <div class="preco"><?= $preco($c['preco']) ?></div>
        <small>Em estoque (<?= (int)$c['estoque'] ?> un.)</small>
        <form method="post" action="<?= $e($url([])) ?>"><input type="hidden" name="plat" value="<?= $e($plat) ?>" class="js-plat"><button type="submit" name="comprar" value="1" class="btn">Comprar físico</button></form>
        <form method="post" action="<?= $e($url([])) ?>"><input type="hidden" name="plat" value="<?= $e($plat) ?>" class="js-plat"><button type="submit" name="carrinho" value="1" class="btn btn--carrinho">Adicionar ao carrinho</button></form>
      <?php elseif ($temDigital): ?>
        <div class="preco"><?= $preco($j['digital']) ?></div>
        <small>Entrega imediata por código digital</small>
        <form method="post" action="<?= $e($url([])) ?>"><input type="hidden" name="plat" value="<?= $e($plat) ?>" class="js-plat"><button type="submit" name="comprar" value="1" class="btn">Comprar digital</button></form>
        <form method="post" action="<?= $e($url([])) ?>"><input type="hidden" name="plat" value="<?= $e($plat) ?>" class="js-plat"><button type="submit" name="carrinho" value="1" class="btn btn--carrinho">Adicionar ao carrinho</button></form>
      <?php else: ?>
        <div class="preco">Em breve</div>
        <small>Ainda sem preço definido</small>
      <?php endif; ?>
    </div>
  </aside>
</div>


<script>

(function () {
  var usuarioLogado = <?= json_encode(!empty($_SESSION['usuario_id'])) ?>;
  var MAPA = <?= json_encode($mapaPlatJs, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var plataforma = <?= json_encode($plat, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;


  function comPlat(endereco, nome) {
    var partes = endereco.split('#');
    var busca  = new URLSearchParams(partes[0].replace(/^\?/, ''));
    busca.set('plat', nome);
    return '?' + busca.toString() + (partes[1] ? '#' + partes[1] : '');
  }


  function aplicarPlataforma(nome) {
    document.querySelectorAll('a.tag[data-plat]').forEach(function (b) {
      var ativo = b.getAttribute('data-plat') === nome;
      b.classList.toggle('on', ativo);
      if (ativo) b.setAttribute('aria-current', 'true'); else b.removeAttribute('aria-current');
    });
    document.querySelectorAll('input.js-plat').forEach(function (i) { i.value = nome; });
    document.querySelectorAll('form[action^="?"]').forEach(function (f) {
      f.setAttribute('action', comPlat(f.getAttribute('action'), nome));
    });
    document.querySelectorAll('a[href^="?"]:not([data-plat])').forEach(function (a) {
      a.setAttribute('href', comPlat(a.getAttribute('href'), nome));
    });
    var rotulo = MAPA[nome] || [nome, nome];
    document.querySelectorAll('.midia__topo b, .midia__plat').forEach(function (el) { el.textContent = rotulo[0]; });
    document.querySelectorAll('.midia__topo small').forEach(function (el) { el.textContent = rotulo[1]; });
  }


  function carregar(url, opcoes) {
    opcoes = opcoes || {};
    opcoes.credentials = 'same-origin';
    opcoes.headers = { 'X-Requested-With': 'fetch' };
    return fetch(url, opcoes).then(function (r) {
      if (r.status === 401) {
        return r.json().then(function (dados) {
          var erro = new Error(dados.erro || 'Você precisa fazer login para acessar esse recurso.');
          erro.loginNecessario = true;
          throw erro;
        });
      }
      return r.text();
    }).then(function (html) {
      var doc = new DOMParser().parseFromString(html, 'text/html');
      [['.banner', true], ['aside .card', true]].forEach(function (par) {
        var antigo = document.querySelector(par[0]), novo = doc.querySelector(par[0]);
        if (antigo && novo) antigo.replaceWith(document.importNode(novo, true));
      });
    });
  }

  document.addEventListener('click', function (ev) {
    if (ev.defaultPrevented || ev.button !== 0 || ev.metaKey || ev.ctrlKey || ev.shiftKey || ev.altKey) return;
    var a = ev.target.closest('a');
    if (!a) return;

    // escolher plataforma
    if (a.matches('a.tag[data-plat]')) {
      ev.preventDefault();
      plataforma = a.getAttribute('data-plat');
      aplicarPlataforma(plataforma);
      if (history.replaceState) history.replaceState(null, '', comPlat(location.search + location.hash, plataforma));
      return;
    }


    if (a.matches('.tabs a[href^="?"], .cond a[href^="?"]')) {
      ev.preventDefault();
      var destino = comPlat(a.getAttribute('href'), plataforma);
      carregar(destino).then(function () {
        if (history.replaceState) history.replaceState(null, '', destino);
      }).catch(function () { location.href = destino; });
    }
  });


  document.addEventListener('submit', function (ev) {
    var f = ev.target;
    if (!f.closest || !f.closest('aside')) return;
    var botao = ev.submitter || f.querySelector('button[type=submit]');
    if (botao && (botao.name === 'comprar' || botao.name === 'carrinho')) return;
    if (botao && botao.name === 'favoritar' && !usuarioLogado) {
      ev.preventDefault();
      window.alert('Você precisa fazer login para acessar esse recurso.');
      return;
    }
    ev.preventDefault();
    var dados = new FormData(f);
    if (botao && botao.name) dados.append(botao.name, botao.value);
    if (botao) botao.disabled = true;
    carregar(f.getAttribute('action'), { method: 'POST', body: dados }).catch(function (erro) {
      if (erro && erro.loginNecessario) {
        if (botao) botao.disabled = false;
        window.alert(erro.message);
        return;
      }
      if (botao) botao.disabled = false;
      if (botao && botao.name) {
        var h = document.createElement('input');
        h.type = 'hidden'; h.name = botao.name; h.value = botao.value;
        f.appendChild(h);
      }
      f.submit();
    });
  });
})();
</script>

<?php include __DIR__ . "/view/footer.php"; ?>

</body>
</html>