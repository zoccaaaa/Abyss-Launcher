<?php
session_start();
require __DIR__ . '/data/jogos.php';
require_once __DIR__ . '/data/conexao.php';
require_once __DIR__ . '/data/inventario.php';
$jogos = inventarioMesclarCatalogo($jogos, $conn, true);
$jogosDestaque = array_values(array_filter(
    $jogos,
    static fn (array $jogo): bool => strcasecmp(trim((string) ($jogo['categoria'] ?? '')), 'destaque') === 0
));
?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Abyss | Início</title>
    <link rel="icon" type="image/png" href="./imagens/logo.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="./css/header.css">
    <link rel="stylesheet" href="./css/index.css">
    <link rel="stylesheet" href="./css/footer.css">
</head>

<body>
    <?php
    require './view/header.php';
    ?>


    <section class="banner" aria-label="Destaque da semana: Phantom Blade Zero" data-video-banner>
        <video class="banner-video" muted loop playsinline preload="none" poster="./imagens/Banner.png"
            aria-hidden="true">
            <source src="./imagens/Video banner.mp4" type="video/mp4">
        </video>
        <div class="banner-conteudo">
            <img class="banner-logo" src="./imagens/Logotipo Phantom Blade Zero.png" alt="Phantom Blade Zero">
            <p class="banner-status">DESTAQUE DA SEMANA</p>
            <div class="acoes">
                <a class="comprar" href="./compra.php?id=phantom-blade-zero">Ver jogo</a>
                <button class="favorito-vitrine" type="button" aria-label="Favoritar" aria-pressed="false"
                    data-favorito-id="phantom-blade-zero"><svg viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M6 3.5h12v18l-6-4-6 4z" />
                    </svg></button>
            </div>
        </div>
    </section>

    <div class="destaques" id="catalogo">
        <div class="titulo">
            <h1>Jogos em destaque</h1>
            <div class="linha"></div>
        </div>

        <div class="jogos">
            <?php foreach ($jogosDestaque as $jogoDestaque): ?>
                <?php
                $imagemDestaque = trim((string) $jogoDestaque['img']);
                $imagemDestaqueSrc = $imagemDestaque === ''
                    ? './imagens/logo.png'
                    : (filter_var($imagemDestaque, FILTER_VALIDATE_URL) !== false
                        ? $imagemDestaque
                        : './' . ltrim($imagemDestaque, './'));
                ?>
                <div class="iten">
                    <img src="<?= htmlspecialchars($imagemDestaqueSrc, ENT_QUOTES, 'UTF-8') ?>"
                        alt="<?= htmlspecialchars((string) $jogoDestaque['nome'], ENT_QUOTES, 'UTF-8') ?>">
                    <div class="informacoes">
                        <h2><?= htmlspecialchars((string) $jogoDestaque['nome'], ENT_QUOTES, 'UTF-8') ?></h2>
                        <p><?= htmlspecialchars((string) ($jogoDestaque['generos'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
                        <div class="final">
                            <h3><?= htmlspecialchars((string) ($jogoDestaque['preco'] ?? 'Consulte o preço'), ENT_QUOTES, 'UTF-8') ?></h3>
                            <a href="./compra.php?id=<?= rawurlencode((string) $jogoDestaque['id']) ?>">Ver jogo <span>&rsaquo;</span></a>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <section class="vitrine" aria-label="Jogos em destaque">
        <article class="jogo-principal" id="jogo-principal">
            <div class="jogo-conteudo">
                <img class="logo-jogo" src="./imagens/remothered nome.png" alt="Remothered: Red Nun’s Legacy" data-logo>
                <p class="disponibilidade" data-status>JÁ DISPONÍVEL</p>
                <p class="descricao" data-descricao>Uma mãe. Uma filha desaparecida. Um mistério esperando pra ser
                    desvendado</p>
                <p class="preco" data-preco>R$ 80,00</p>
                <div class="acoes">
                    <a class="comprar" href="./compra.php?id=remothered-red-nuns-legacy" data-comprar-vitrine>Compre agora</a>
                    <button class="favorito-vitrine" type="button" aria-label="Favoritar" aria-pressed="false"
                        data-favoritar-vitrine><svg viewBox="0 0 24 24" aria-hidden="true">
                            <path
                                d="M20.8 4.6a5.4 5.4 0 0 0-7.6 0L12 5.8l-1.2-1.2a5.4 5.4 0 0 0-7.6 7.6l1.2 1.2L12 21l7.6-7.6 1.2-1.2a5.4 5.4 0 0 0 0-7.6Z" />
                        </svg></button>
                </div>
            </div>
        </article>
        <nav class="lista-jogos" aria-label="Escolher jogo em destaque">
            <button class="jogo-opcao" type="button" data-jogo="vampyr" aria-pressed="false"><img
                    src="./imagens/Vampir.png" alt=""><span>Vampir</span><i></i></button>
            <button class="jogo-opcao selecionado" type="button" data-jogo="remothered" aria-pressed="true"><img
                    src="./imagens/remothered.png" alt=""><span>Remothered:<br> Red Nun’s...</span><i></i></button>
            <button class="jogo-opcao" type="button" data-jogo="lego" aria-pressed="false"><img
                    src="./imagens/LEGO Batman.png" alt=""><span>Lego Batman: O ..</span><i></i></button>
            <button class="jogo-opcao" type="button" data-jogo="corsair" aria-pressed="false"><img
                    src="./imagens/Corsair.png" alt=""><span>Corsair cove</span><i></i></button>
        </nav>
    </section>

    <section class="descubra" aria-label="Descubra algo novo">
        <div class="descubra-titulo">
            <h1>Descobrir algo novo</h1>
            <div class="linha"></div>
        </div>
        <div class="descubra-conteudo">
            <article class="descubra-banner">
                <img src="./imagens/descubra.png" alt="Descobrir algo novo">
                <h2>Descobrir<br>algo novo</h2>
                <a href="./catalogo.php">Ver catálogo</a>
            </article>
            <div class="descubra-jogos">
                <div class="descubra-jogo"><a class="descubra-jogo-link" href="./compra.php?id=sorry-were-closed"><img
                            src="./imagens/Sorry We Are Closed.png" alt=""><span><strong>Sorry were
                                closed</strong><small>R$ 21,99</small></span></a><button class="favoritar" type="button" data-favorito-id="sorry-were-closed"
                        aria-label="Favoritar" aria-pressed="false"><svg viewBox="0 0 24 24" aria-hidden="true">
                            <path
                                d="M20.8 4.6a5.4 5.4 0 0 0-7.6 0L12 5.8l-1.2-1.2a5.4 5.4 0 0 0-7.6 7.6l1.2 1.2L12 21l7.6-7.6 1.2-1.2a5.4 5.4 0 0 0 0-7.6Z" />
                        </svg></button></div>
                <div class="descubra-jogo"><a class="descubra-jogo-link" href="./compra.php?id=metro-2039"><img
                            src="./imagens/Metro 2030.png" alt=""><span><strong>Metro 2039</strong><small>R$
                                359,99</small></span></a><button class="favoritar" type="button" data-favorito-id="metro-2039" aria-label="Favoritar"
                        aria-pressed="false"><svg viewBox="0 0 24 24" aria-hidden="true">
                            <path
                                d="M20.8 4.6a5.4 5.4 0 0 0-7.6 0L12 5.8l-1.2-1.2a5.4 5.4 0 0 0-7.6 7.6l1.2 1.2L12 21l7.6-7.6 1.2-1.2a5.4 5.4 0 0 0 0-7.6Z" />
                        </svg></button></div>
                <div class="descubra-jogo"><a class="descubra-jogo-link" href="./compra.php?id=permafrost"><img
                            src="./imagens/Permafrost.png" alt=""><span><strong>Permafrost</strong><small>R$
                                65,99</small></span></a><button class="favoritar" type="button" data-favorito-id="permafrost" aria-label="Favoritar"
                        aria-pressed="false"><svg viewBox="0 0 24 24" aria-hidden="true">
                            <path
                                d="M20.8 4.6a5.4 5.4 0 0 0-7.6 0L12 5.8l-1.2-1.2a5.4 5.4 0 0 0-7.6 7.6l1.2 1.2L12 21l7.6-7.6 1.2-1.2a5.4 5.4 0 0 0 0-7.6Z" />
                        </svg></button></div>
                <div class="descubra-jogo"><a class="descubra-jogo-link" href="./compra.php?id=beautiful-light"><img
                            src="./imagens/Beautiful ligth.png" alt=""><span><strong>Beautiful Light</strong><small>R$
                                229,99</small></span></a><button class="favoritar" type="button" data-favorito-id="beautiful-light" aria-label="Favoritar"
                        aria-pressed="false"><svg viewBox="0 0 24 24" aria-hidden="true">
                            <path
                                d="M20.8 4.6a5.4 5.4 0 0 0-7.6 0L12 5.8l-1.2-1.2a5.4 5.4 0 0 0-7.6 7.6l1.2 1.2L12 21l7.6-7.6 1.2-1.2a5.4 5.4 0 0 0 0-7.6Z" />
                        </svg></button></div>
                <div class="descubra-jogo"><a class="descubra-jogo-link" href="./compra.php?id=forever-ago"><img
                            src="./imagens/Forever ago.png" alt=""><span><strong>Forever Ago</strong><small>R$
                                70,00</small></span></a><button class="favoritar" type="button" data-favorito-id="forever-ago" aria-label="Favoritar"
                        aria-pressed="false"><svg viewBox="0 0 24 24" aria-hidden="true">
                            <path
                                d="M20.8 4.6a5.4 5.4 0 0 0-7.6 0L12 5.8l-1.2-1.2a5.4 5.4 0 0 0-7.6 7.6l1.2 1.2L12 21l7.6-7.6 1.2-1.2a5.4 5.4 0 0 0 0-7.6Z" />
                        </svg></button></div>
                <div class="descubra-jogo"><a class="descubra-jogo-link" href="./compra.php?id=out-of-words"><img
                            src="./imagens/Out of word.png" alt=""><span><strong>Out of words</strong><small>R$
                                199,99</small></span></a><button class="favoritar" type="button" data-favorito-id="out-of-words" aria-label="Favoritar"
                        aria-pressed="false"><svg viewBox="0 0 24 24" aria-hidden="true">
                            <path
                                d="M20.8 4.6a5.4 5.4 0 0 0-7.6 0L12 5.8l-1.2-1.2a5.4 5.4 0 0 0-7.6 7.6l1.2 1.2L12 21l7.6-7.6 1.2-1.2a5.4 5.4 0 0 0 0-7.6Z" />
                        </svg></button></div>
            </div>
        </div>
    </section>

    <section class="descontos" aria-label="Descontos em destaque">
        <div class="descontos-titulo">
            <h1>Descontos em destaque</h1>
            <div class="linha"></div>
        </div>
        <div class="descontos-jogos">
            <a class="desconto-jogo" href="./compra.php?id=rise-tomb-raider">
                <img src="./imagens/Tomb raider.png" alt="Rise of the Tomb Raider: 20 Year Celebration">
                <p class="categoria">Jogo base</p>
                <h2>Rise of the Tomb Raider:<br>20 year celebration</h2>
                <div class="precos-desconto"><span class="porcentagem">-90%</span><del>R$ 95,00</del><strong>R$
                        9,50</strong></div>
            </a>
            <a class="desconto-jogo" href="./compra.php?id=tomb-raider-goty">
                <img src="./imagens/Tomb Raider GOTY.png" alt="Tomb Raider GOTY">
                <p class="categoria">Jogo base</p>
                <h2>Tomb Raider GOTY</h2>
                <div class="precos-desconto"><span class="porcentagem">-90%</span><del>R$ 39,00</del><strong>R$
                        3,90</strong></div>
            </a>
            <a class="desconto-jogo" href="./compra.php?id=metro-exodus">
                <img src="./imagens/Metro Exodus.png" alt="Metro Exodus">
                <p class="categoria">Jogo base</p>
                <h2>Metro Exodus</h2>
                <div class="precos-desconto"><span class="porcentagem">-90%</span><del>R$ 149,00</del><strong>R$
                        14,90</strong></div>
            </a>
        </div>
    </section>

    <section class="lancamentos" aria-label="Novos lançamentos">
        <div class="lancamentos-titulo">
            <h1>Novos lançamentos</h1>
            <div class="linha"></div>
        </div>
        <div class="lancamentos-conteudo">
            <article class="lancamentos-banner">
                <img src="./imagens/Verde lancamentos.png" alt="">
                <h2>Novos<br>lançamentos</h2>
                <a href="./catalogo.php">Ver catálogo</a>
            </article>
            <div class="lancamentos-jogos">
                <div class="lancamento-jogo"><a class="lancamento-jogo-link" href="./compra.php?id=lost-twins-2"><img
                            src="./imagens/Lost twin.png" alt=""><span><strong>Lost twins II</strong><small>Em
                                breve!</small></span></a><button class="favoritar" type="button" data-favorito-id="lost-twins-2" aria-label="Favoritar"
                        aria-pressed="false"><svg viewBox="0 0 24 24" aria-hidden="true">
                            <path
                                d="M20.8 4.6a5.4 5.4 0 0 0-7.6 0L12 5.8l-1.2-1.2a5.4 5.4 0 0 0-7.6 7.6l1.2 1.2L12 21l7.6-7.6 1.2-1.2a5.4 5.4 0 0 0 0-7.6Z" />
                        </svg></button></div>
                <div class="lancamento-jogo"><a class="lancamento-jogo-link" href="./compra.php?id=tattoo-shop-simulator"><img
                            src="./imagens/Tatto shop simulator.png" alt=""><span><strong>Tattoo Shop
                                Simulator</strong><small>R$ 50,99</small></span></a><button class="favoritar" data-favorito-id="tattoo-shop-simulator"
                        type="button" aria-label="Favoritar" aria-pressed="false"><svg viewBox="0 0 24 24"
                            aria-hidden="true">
                            <path
                                d="M20.8 4.6a5.4 5.4 0 0 0-7.6 0L12 5.8l-1.2-1.2a5.4 5.4 0 0 0-7.6 7.6l1.2 1.2L12 21l7.6-7.6 1.2-1.2a5.4 5.4 0 0 0 0-7.6Z" />
                        </svg></button></div>
                <div class="lancamento-jogo"><a class="lancamento-jogo-link" href="./compra.php?id=my-dear-exe"><img
                            src="./imagens/My dear.exe.png" alt=""><span><strong>My dear.exe</strong><small>R$
                                20,99</small></span></a><button class="favoritar" type="button" data-favorito-id="my-dear-exe" aria-label="Favoritar"
                        aria-pressed="false"><svg viewBox="0 0 24 24" aria-hidden="true">
                            <path
                                d="M20.8 4.6a5.4 5.4 0 0 0-7.6 0L12 5.8l-1.2-1.2a5.4 5.4 0 0 0-7.6 7.6l1.2 1.2L12 21l7.6-7.6 1.2-1.2a5.4 5.4 0 0 0 0-7.6Z" />
                        </svg></button></div>
                <div class="lancamento-jogo"><a class="lancamento-jogo-link" href="./compra.php?id=deadly-match"><img
                            src="./imagens/Deadly Match.png" alt=""><span><strong>Deadly match</strong><small>R$
                                15,99</small></span></a><button class="favoritar" type="button" data-favorito-id="deadly-match" aria-label="Favoritar"
                        aria-pressed="false"><svg viewBox="0 0 24 24" aria-hidden="true">
                            <path
                                d="M20.8 4.6a5.4 5.4 0 0 0-7.6 0L12 5.8l-1.2-1.2a5.4 5.4 0 0 0-7.6 7.6l1.2 1.2L12 21l7.6-7.6 1.2-1.2a5.4 5.4 0 0 0 0-7.6Z" />
                        </svg></button></div>
                <div class="lancamento-jogo"><a class="lancamento-jogo-link" href="./compra.php?id=loftia"><img
                            src="./imagens/Loftia.png" alt=""><span><strong>Loftia</strong><small>R$
                                70,99</small></span></a><button class="favoritar" type="button" data-favorito-id="loftia" aria-label="Favoritar"
                        aria-pressed="false"><svg viewBox="0 0 24 24" aria-hidden="true">
                            <path
                                d="M20.8 4.6a5.4 5.4 0 0 0-7.6 0L12 5.8l-1.2-1.2a5.4 5.4 0 0 0-7.6 7.6l1.2 1.2L12 21l7.6-7.6 1.2-1.2a5.4 5.4 0 0 0 0-7.6Z" />
                        </svg></button></div>
                <div class="lancamento-jogo"><a class="lancamento-jogo-link" href="./compra.php?id=robot-mil"><img
                            src="./imagens/RObot mil.png" alt=""><span><strong>Robot mil</strong><small>R$
                                12,99</small></span></a><button class="favoritar" type="button" data-favorito-id="robot-mil" aria-label="Favoritar"
                        aria-pressed="false"><svg viewBox="0 0 24 24" aria-hidden="true">
                            <path
                                d="M20.8 4.6a5.4 5.4 0 0 0-7.6 0L12 5.8l-1.2-1.2a5.4 5.4 0 0 0-7.6 7.6l1.2 1.2L12 21l7.6-7.6 1.2-1.2a5.4 5.4 0 0 0 0-7.6Z" />
                        </svg></button></div>
            </div>
        </div>
    </section>

    <script>
        (() => {
            const jogos = {
                vampyr: { id: 'vampir', banner: './imagens/vampyr banner.jpg', logo: './imagens/vampyr logo.png', alt: 'Vampyr', descricao: 'Em uma Londres tomada pela doença, escolha quem vive e quem morre.', preco: 'R$ 59,99' },
                remothered: { id: 'remothered-red-nuns-legacy', banner: './imagens/Remothered Banner.png', logo: './imagens/remothered nome.png', alt: 'Remothered: Red Nun’s Legacy', descricao: 'Uma mãe. Uma filha desaparecida. Um mistério esperando pra ser desvendado', preco: 'R$ 80,00' },
                lego: { id: 'lego-batman', banner: './imagens/LEGO batman banner.jpg', logo: './imagens/Logo lego batman.png', alt: 'LEGO Batman', descricao: 'Vista a capa, proteja Gotham e viva uma aventura cheia de ação.', preco: 'R$ 99,99' },
                corsair: { id: 'corsair-cove', banner: './imagens/Corsair banner.jpg', logo: './imagens/Corsair Cove logo.png', alt: 'Corsair Cove', descricao: 'Explore novos mares e descubra os segredos de Corsair Cove.', preco: 'R$ 49,99' }
            };
            const favoritosAtuais = new Set();
            const aliasesFavoritos = <?= json_encode(inventarioAliases(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
            const principal = document.querySelector('#jogo-principal');
            const favoritoPrincipal = principal.querySelector('[data-favoritar-vitrine]');
            const linkCompraVitrine = principal.querySelector('[data-comprar-vitrine]');
            const botoes = [...document.querySelectorAll('.jogo-opcao')];
            let atual = 1;
            let timer;

            function normalizarIdFavorito(id) {
                return aliasesFavoritos[id] || id;
            }

            function aplicarFavorito(id, favoritado) {
                id = normalizarIdFavorito(id);
                if (favoritado) favoritosAtuais.add(id);
                else favoritosAtuais.delete(id);

                document.querySelectorAll('[data-favorito-id]').forEach((botao) => {
                    if (normalizarIdFavorito(botao.dataset.favoritoId) !== id) return;
                    botao.setAttribute('aria-pressed', favoritado ? 'true' : 'false');
                    botao.setAttribute('aria-label', favoritado ? 'Remover dos favoritos' : 'Favoritar');
                    if (botao.hasAttribute('title')) {
                        botao.title = favoritado ? 'Remover dos favoritos' : 'Favoritar';
                    }
                });
            }

            function selecionar(indice, automatico = false) {
                atual = indice;
                const botao = botoes[indice];
                const jogo = jogos[botao.dataset.jogo];
                principal.classList.remove('trocando');
                void principal.offsetWidth;
                principal.classList.add('trocando');
                favoritoPrincipal.dataset.favoritoId = jogo.id;
                aplicarFavorito(jogo.id, favoritosAtuais.has(jogo.id));
                linkCompraVitrine.href = `./compra.php?id=${encodeURIComponent(jogo.id)}`;
                principal.style.backgroundImage = `linear-gradient(90deg, rgba(0,0,0,.86), rgba(0,0,0,.28) 58%, rgba(0,0,0,.05)), url("${jogo.banner}")`;
                principal.querySelector('[data-logo]').src = jogo.logo;
                principal.querySelector('[data-logo]').alt = jogo.alt;
                principal.querySelector('[data-descricao]').textContent = jogo.descricao;
                principal.querySelector('[data-preco]').textContent = jogo.preco;
                botoes.forEach((item, i) => {
                    item.classList.toggle('selecionado', i === indice);
                    item.setAttribute('aria-pressed', i === indice ? 'true' : 'false');
                    item.style.setProperty('--progresso', '0%');
                });
                clearInterval(timer);
                let progresso = 0;
                timer = setInterval(() => {
                    progresso += 2;
                    botao.style.setProperty('--progresso', `${progresso}%`);
                    if (progresso >= 100) selecionar((atual + 1) % botoes.length, true);
                }, 140);
            }
            botoes.forEach((botao, indice) => botao.addEventListener('click', () => selecionar(indice)));
            selecionar(atual, true);
            const banner = document.querySelector('[data-video-banner]');
            const bannerVideo = banner.querySelector('.banner-video');

            function iniciarVideoBanner() {
                banner.classList.add('video-ativo');
                const reproducao = bannerVideo.play();
                if (reproducao && typeof reproducao.catch === 'function') {
                    reproducao.catch(() => banner.classList.remove('video-ativo'));
                }
            }

            function pausarVideoBanner() {
                bannerVideo.pause();
                bannerVideo.currentTime = 0;
                banner.classList.remove('video-ativo');
            }

            banner.addEventListener('pointerenter', (evento) => {
                if (evento.pointerType === 'mouse') iniciarVideoBanner();
            });
            banner.addEventListener('pointerleave', pausarVideoBanner);
            banner.addEventListener('focusin', iniciarVideoBanner);
            banner.addEventListener('focusout', (evento) => {
                if (!banner.contains(evento.relatedTarget)) pausarVideoBanner();
            });
            async function carregarFavoritos() {
                const resposta = await fetch('./data/favoritos_api.php?ids=1');
                const dados = await resposta.json();
                if (!resposta.ok || !Array.isArray(dados.ids)) {
                    throw new Error(dados.erro || 'Resposta inválida ao carregar favoritos.');
                }
                dados.ids.forEach((id) => aplicarFavorito(String(id), true));
            }

            async function alternarFavorito(botao) {
                const id = normalizarIdFavorito(botao.dataset.favoritoId);
                if (!id) return;

                const botoesDoJogo = [...document.querySelectorAll('[data-favorito-id]')]
                    .filter((item) => normalizarIdFavorito(item.dataset.favoritoId) === id);
                botoesDoJogo.forEach((item) => { item.disabled = true; });
                try {
                    const resposta = await fetch('./data/favoritos_api.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
                        body: new URLSearchParams({ id })
                    });
                    const dados = await resposta.json();
                    if (!resposta.ok || typeof dados.favoritado !== 'boolean') {
                        const erro = new Error(dados.erro || 'Resposta inválida ao atualizar favoritos.');
                        erro.loginNecessario = resposta.status === 401;
                        throw erro;
                    }
                    aplicarFavorito(id, dados.favoritado);
                } catch (erro) {
                    console.error('Falha ao atualizar favoritos:', erro);
                    if (erro && erro.loginNecessario) aplicarFavorito(id, false);
                    window.alert(erro && erro.message ? erro.message : 'Não foi possível atualizar os favoritos. Tente novamente.');
                } finally {
                    botoesDoJogo.forEach((item) => { item.disabled = false; });
                }
            }

            document.addEventListener('click', (evento) => {
                const botao = evento.target.closest('[data-favorito-id]');
                if (botao) alternarFavorito(botao);
            });

            carregarFavoritos().catch((erro) => {
                console.error('Falha ao carregar favoritos:', erro);
                window.alert('Não foi possível carregar os favoritos.');
            });
        })();
    </script>

    <?php
    require './view/footer.php';
    ?>
</body>

</html>