<?php

$pastaImagens = './img';


$imagemLogo         = $pastaImagens . '/logo.png';   
$imagemPerfilPadrao = $pastaImagens . '/PERFIL.png';  

$usuarioLogado = !empty($_SESSION['usuario_id']);
$tipoUsuario = $_SESSION['usuario_tipo'] ?? '';

if ($usuarioLogado) {
    require_once __DIR__ . '/../data/conexao.php';
    $consultaCabecalho = $conn->prepare('SELECT nome, tipo, ativo, foto_perfil FROM usuarios WHERE id_usuario=?');
    $consultaCabecalho->bind_param('i', $_SESSION['usuario_id']);
    $consultaCabecalho->execute();
    $usuarioCabecalho = $consultaCabecalho->get_result()->fetch_assoc();

    if (!$usuarioCabecalho || (int) $usuarioCabecalho['ativo'] !== 1) {
        $_SESSION = [];
        session_destroy();
        $usuarioLogado = false;
        $tipoUsuario = '';
    } else {
        $_SESSION['usuario_nome'] = $usuarioCabecalho['nome'];
        $_SESSION['usuario_tipo'] = $usuarioCabecalho['tipo'];
        $tipoUsuario = $usuarioCabecalho['tipo'];
    }
}

$usuarioAdmin = $usuarioLogado && $tipoUsuario === 'admin';
$fotoCabecalhoPadrao = !$usuarioLogado || empty($usuarioCabecalho['foto_perfil']);
$fotoCabecalho = !$fotoCabecalhoPadrao ? './' . ltrim($usuarioCabecalho['foto_perfil'], '/') : $imagemPerfilPadrao;
$paginaAtual = basename($_SERVER['PHP_SELF'] ?? '');


$baseJogoBusca = './compra.php';
$sepBusca = strpos($baseJogoBusca, '?') === false ? '?' : '&';


$catalogoBusca = $jogos ?? null;
if (!is_array($catalogoBusca)) {
    $arquivoJogosBusca = __DIR__ . '/../data/jogos.php';
    $catalogoBusca = file_exists($arquivoJogosBusca)
        ? (static function ($arquivo) {
            include $arquivo;
            return isset($jogos) && is_array($jogos) ? $jogos : [];
        })($arquivoJogosBusca)
        : [];
}


$itensBusca = [];
foreach ($catalogoBusca as $slugBusca => $itemBusca) {
    $nomeBusca = $itemBusca["titulo"] ?? $itemBusca["nome"] ?? "";

    $precoBusca = $itemBusca["preco"] ?? "";
    $valoresBusca = array_column($itemBusca["condicoes"] ?? [], "preco");
    if (isset($itemBusca["digital"])) $valoresBusca[] = $itemBusca["digital"];
    if ($valoresBusca) {
        $precoBusca = "A partir de R$ " . number_format(min($valoresBusca), 2, ",", ".");
    }

    $generosBusca = $itemBusca["generos"] ?? $itemBusca["genero"] ?? "";
    if (is_array($generosBusca)) {
        $generosBusca = implode(", ", $generosBusca);
    }

    $itensBusca[] = [
        "id"      => $slugBusca,
        "nome"    => (string) $nomeBusca,
        "generos" => (string) $generosBusca,
        "preco"   => (string) $precoBusca,
        "img"     => trim((string)($itemBusca["img"] ?? $itemBusca["imagem"] ?? "")),
        "url"     => $baseJogoBusca . $sepBusca . "id=" . urlencode((string)($itemBusca["id"] ?? $slugBusca)),
    ];
}
unset($catalogoBusca, $arquivoJogosBusca, $slugBusca, $itemBusca, $nomeBusca, $precoBusca, $valoresBusca, $generosBusca);
?>
<header class="header-navegacao">
    <div class="esquerda">
      <img class="logo-abyss" src="<?= htmlspecialchars($imagemLogo, ENT_QUOTES, 'UTF-8') ?>" alt="Abyss Launcher">
      <a href="./index.php" class="<?= $paginaAtual === 'index.php' ? 'ativo' : '' ?>">Início</a>
      <a href="./catalogo.php#filtro" class="<?= $paginaAtual === 'catalogo.php' ? 'ativo' : '' ?>">Catálogo</a>
      <a href="./sobre.php" class="<?= $paginaAtual === 'sobre.php' ? 'ativo' : '' ?>">Sobre nós</a>
    </div>

    <div class="meio">
      <input type="search" class="pesquisa" id="pesquisaHeader" aria-label="Pesquisar" placeholder="" autocomplete="off">
      <button type="button" class="botao-pesquisa" aria-label="Buscar">
        <svg viewBox="0 0 24 24" aria-hidden="true">
          <circle cx="10.8" cy="10.8" r="6.3"></circle>
          <path d="m15.5 15.5 4.2 4.2"></path>
        </svg>
      </button>
      <div class="resultados" id="resultadosBusca" role="listbox" hidden></div>
    </div>

    <div class="direita">
      <details class="menu-perfil">
        <summary aria-label="Abrir opções da conta">
          <img class="<?= $fotoCabecalhoPadrao ? 'foto-perfil-padrao' : '' ?>" src="<?= htmlspecialchars($fotoCabecalho, ENT_QUOTES, 'UTF-8') ?>" alt="Foto de perfil">
        </summary>
        <nav class="opcoes-perfil" aria-label="Opções da conta">
          <?php if ($usuarioLogado): ?>
            <span class="nome-perfil">Olá, <?= htmlspecialchars($_SESSION['usuario_nome'] ?? 'Usuário', ENT_QUOTES, 'UTF-8') ?></span>
            <?php if ($usuarioAdmin): ?>
              <a class="opcao-admin" href="./painel.php">Painel administrativo</a>
            <?php endif; ?>
            <a href="./perfil.php#editar-perfil">Editar perfil</a>
            <a class="opcao-favoritos" href="<?= htmlspecialchars($URL_FAVORITOS ?? './favoritos.php', ENT_QUOTES, 'UTF-8') ?>">Favoritos</a>
            <a class="opcao-biblioteca" href="<?= htmlspecialchars($URL_BIBLIOTECA ?? './biblioteca.php', ENT_QUOTES, 'UTF-8') ?>">Biblioteca</a>
            <a class="opcao-notificacoes" href="./notificacoes.php">
              Notificações <span class="contador-notificacoes" data-contador-notificacoes aria-label="Notificações não lidas" hidden></span>
            </a>
            <a href="./Carrinho-nv.php">Carrinho</a>
            <a href="./data/sair.php">Sair</a>
          <?php else: ?>
            <a href="./login.php">Entrar</a>
            <a class="opcao-favoritos" href="<?= htmlspecialchars($URL_FAVORITOS ?? './favoritos.php', ENT_QUOTES, 'UTF-8') ?>">Favoritos</a>
            <a class="opcao-biblioteca" href="<?= htmlspecialchars($URL_BIBLIOTECA ?? './biblioteca.php', ENT_QUOTES, 'UTF-8') ?>">Biblioteca</a>
            <a href="./Carrinho-nv.php">Carrinho</a>
          <?php endif; ?>
        </nav>
      </details>
    </div>
</header>

<script>
document.addEventListener('click', (evento) => {
  document.querySelectorAll('.menu-perfil[open]').forEach((menu) => {
    if (!menu.contains(evento.target) || evento.target.closest('.opcoes-perfil a')) {
      menu.removeAttribute('open');
    }
  });
});
</script>

<?php if ($usuarioLogado): ?>
<script>
(function () {
  const badge = document.querySelector('[data-contador-notificacoes]');
  if (!badge) return;

  async function atualizarNotificacoes() {
    try {
      const resposta = await fetch('./data/notificacoes_count_api.php', {
        credentials: 'same-origin',
        cache: 'no-store',
        headers: { 'Accept': 'application/json' }
      });
      if (!resposta.ok) throw new Error('Não foi possível atualizar as notificações.');
      const dados = await resposta.json();
      if (!dados.success || !Number.isInteger(dados.nao_lidas)) {
        throw new Error(dados.error || dados.erro || 'Resposta inválida do servidor.');
      }
      badge.textContent = dados.nao_lidas > 99 ? '99+' : String(dados.nao_lidas);
      badge.hidden = dados.nao_lidas < 1;
    } catch (erro) {
      console.error(erro);
    }
  }

  atualizarNotificacoes();
  window.setInterval(atualizarNotificacoes, 60000);
})();
</script>
<?php endif; ?>

<script>
(function () {
  var JOGOS      = <?= json_encode($itensBusca, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var MAX        = 6;
  var campo      = document.getElementById("pesquisaHeader");
  var lista      = document.getElementById("resultadosBusca");
  var botao      = document.querySelector(".botao-pesquisa");
  var atual      = -1;
  var encontrados = [];

 
  function normalizar(texto) {
    var saida = "", mapa = [];
    for (var i = 0; i < texto.length; i++) {
      var n = texto[i].normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase();
      for (var k = 0; k < n.length; k++) { saida += n[k]; mapa.push(i); }
    }
    return { texto: saida, mapa: mapa };
  }

  function limpar(t) { return normalizar(t).texto; }

  function destacar(el, texto, termo) {
    var n = normalizar(texto);
    var pos = n.texto.indexOf(termo);
    if (pos === -1) { el.textContent = texto; return; }
    var ini = n.mapa[pos];
    var fim = n.mapa[pos + termo.length - 1] + 1;
    var mark = document.createElement("mark");
    mark.textContent = texto.slice(ini, fim);
    el.appendChild(document.createTextNode(texto.slice(0, ini)));
    el.appendChild(mark);
    el.appendChild(document.createTextNode(texto.slice(fim)));
  }

  function fechar() {
    lista.hidden = true;
    atual = -1;
  }

  function marcar(i) {
    var itens = lista.querySelectorAll(".resultado");
    itens.forEach(function (el, n) { el.classList.toggle("selecionado", n === i); });
    atual = i;
  }

 
  function irPara(jogo) {
    fechar();
    window.location.href = jogo.url;
  }


  function verTodos() {
    if (encontrados.length) irPara(encontrados[0]);
  }

  function desenhar() {
    var termoOriginal = campo.value.trim();
    if (!termoOriginal) { fechar(); return; }
    var termo = limpar(termoOriginal);

    encontrados = JOGOS.filter(function (j) {
      return limpar(j.nome).indexOf(termo) !== -1;
    });

    lista.innerHTML = "";
    atual = -1;

    if (!encontrados.length) {
      var vazio = document.createElement("p");
      vazio.className = "sem-resultado";
      vazio.textContent = "Nenhum jogo encontrado para \u201c" + termoOriginal + "\u201d";
      lista.appendChild(vazio);
      lista.hidden = false;
      return;
    }

    encontrados.slice(0, MAX).forEach(function (j, n) {
      var item = document.createElement("div");
      item.className = "resultado";
      item.setAttribute("role", "option");

      var img = document.createElement("img");
      img.src = j.img;
      img.alt = "";

      var info = document.createElement("div");
      info.className = "info";
      var nome = document.createElement("p");
      nome.className = "nome";
      destacar(nome, j.nome, termo);
      var meta = document.createElement("p");
      meta.className = "meta";
      meta.textContent = j.generos;
      info.appendChild(nome);
      info.appendChild(meta);

      var preco = document.createElement("span");
      preco.className = "preco";
      preco.textContent = j.preco;

      item.appendChild(img);
      item.appendChild(info);
      item.appendChild(preco);
      item.addEventListener("mousemove", function () { marcar(n); });
      item.addEventListener("click", function () { irPara(j); });
      lista.appendChild(item);
    });

    var todos = document.createElement("div");
    todos.className = "ver-todos";
    todos.textContent = "Ver todos os resultados para \u201c" + termoOriginal + "\u201d";
    todos.addEventListener("click", verTodos);
    lista.appendChild(todos);

    lista.hidden = false;
  }

  campo.addEventListener("input", desenhar);
  campo.addEventListener("focus", desenhar);

  campo.addEventListener("keydown", function (e) {
    var total = Math.min(encontrados.length, MAX);
    if (e.key === "ArrowDown" && total) {
      e.preventDefault();
      marcar((atual + 1) % total);
    } else if (e.key === "ArrowUp" && total) {
      e.preventDefault();
      marcar((atual - 1 + total) % total);
    } else if (e.key === "Enter") {
      e.preventDefault();
      if (atual >= 0 && encontrados[atual]) irPara(encontrados[atual]);
      else verTodos();
    } else if (e.key === "Escape") {
      fechar();
    }
  });

  botao.addEventListener("click", function () {
    if (campo.value.trim()) verTodos(); else campo.focus();
  });

  document.addEventListener("click", function (e) {
    if (!e.target.closest(".meio")) fechar();
  });
})();
</script>
