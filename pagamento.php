<?php
require './data/auth.php';
require_once __DIR__ . '/data/inventario.php';
require_once __DIR__ . '/data/carrinho.php';
inventarioSemear($conn);

$itensCarrinho = is_array($_SESSION['carrinho'] ?? null) ? $_SESSION['carrinho'] : [];
$pedidoSucesso = $_SESSION['pedido_sucesso'] ?? null;
if (!$pedidoSucesso && !$itensCarrinho) {
    header('Location: ./Carrinho-nv.php');
    exit;
}

$consultaPerfil = $conn->prepare('SELECT cep FROM usuarios WHERE id_usuario=? LIMIT 1');
$consultaPerfil->bind_param('i', $_SESSION['usuario_id']);
$consultaPerfil->execute();
$cepPerfil = (string) ($consultaPerfil->get_result()->fetch_assoc()['cep'] ?? '');
$resumo = carrinhoResumo($itensCarrinho, $_SESSION['cupom'] ?? null, $cepPerfil);
$temItemFisico = (bool) array_filter(
    $itensCarrinho,
    static fn (array $item): bool => ($item['tipo'] ?? '') === 'fisico'
);
$cepFormatado = preg_replace('/^(\d{5})(\d{3})$/', '$1-$2', preg_replace('/\D/', '', $cepPerfil));
$erroPagamento = $_SESSION['erro_pagamento'] ?? '';
unset($_SESSION['erro_pagamento']);
$errosEstoque = [];
foreach ($itensCarrinho as $item) {
    $linha = inventarioBuscar($conn, (string) ($item['id'] ?? ''));
    $estoque = !$linha || (int) $linha['ativo'] !== 1
        ? 0
        : (($item['tipo'] ?? '') === 'digital'
            ? (int) $linha['estoque_online']
            : (int) $linha['estoque_fisico']);
    if ($estoque < (int) ($item['qtd'] ?? 0)) {
        $errosEstoque[] = (string) ($item['titulo'] ?? 'Um dos jogos') . ' está sem estoque suficiente.';
    }
}

if (empty($_SESSION['csrf_pagamento'])) {
    $_SESSION['csrf_pagamento'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirmar_pagamento'])) {
    $csrf = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    if (!hash_equals($_SESSION['csrf_pagamento'], $csrf)) {
        $_SESSION['erro_pagamento'] = 'Sua sessão expirou. Volte ao pedido e tente novamente.';
        header('Location: ./pagamento.php');
        exit;
    }

    if ($resumo['frete'] === null) {
        $_SESSION['erro_pagamento'] = 'Cadastre um CEP válido no perfil para calcular a entrega física.';
        header('Location: ./finalizar.php');
        exit;
    }

    $transacaoAberta = false;
    try {
        $conn->begin_transaction();
        $transacaoAberta = true;
        $estoquesBloqueados = [];
        $itensPedido = [];
        $consultaEstoque = $conn->prepare(
            'SELECT id_jogo, ativo, estoque_online, estoque_fisico FROM jogos WHERE slug=? FOR UPDATE'
        );

        foreach ($itensCarrinho as $item) {
            $slug = (string) ($item['id'] ?? '');
            $quantidade = max(1, (int) ($item['qtd'] ?? 1));
            if (!isset($estoquesBloqueados[$slug])) {
                $consultaEstoque->bind_param('s', $slug);
                $consultaEstoque->execute();
                $estoqueAtual = $consultaEstoque->get_result()->fetch_assoc();
                if (!$estoqueAtual || (int) $estoqueAtual['ativo'] !== 1) {
                    throw new RuntimeException('Um dos jogos foi desativado. Revise o carrinho.');
                }
                $estoquesBloqueados[$slug] = [
                    'id_jogo' => (int) $estoqueAtual['id_jogo'],
                    'estoque_online' => (int) $estoqueAtual['estoque_online'],
                    'estoque_fisico' => (int) $estoqueAtual['estoque_fisico'],
                ];
            }

            $tipoItem = ($item['tipo'] ?? '') === 'digital' ? 'digital' : 'fisico';
            $colunaEstoque = $tipoItem === 'digital' ? 'estoque_online' : 'estoque_fisico';

            if ($estoquesBloqueados[$slug][$colunaEstoque] < $quantidade) {
                throw new RuntimeException('O estoque de ' . (string) ($item['titulo'] ?? 'um jogo') . ' mudou. Revise o carrinho.');
            }

            $estoquesBloqueados[$slug][$colunaEstoque] -= $quantidade;
            $itensPedido[] = [
                'id_jogo' => $estoquesBloqueados[$slug]['id_jogo'],
                'quantidade' => $quantidade,
            ];
        }

        $usuarioId = (int) $_SESSION['usuario_id'];
        $totalPedido = $resumo['total'];
        $inserirPedido = $conn->prepare('INSERT INTO pedidos (id_usuario, valor_total) VALUES (?, ?)');
        $inserirPedido->bind_param('id', $usuarioId, $totalPedido);
        $inserirPedido->execute();
        $pedidoId = (int) $conn->insert_id;

        $inserirItem = $conn->prepare('INSERT INTO itens_pedido (id_pedido, id_jogo, quantidade) VALUES (?, ?, ?)');
        $atualizarEstoque = $conn->prepare(
            'UPDATE jogos SET estoque_online=?, estoque_fisico=?, estoque=? WHERE id_jogo=?'
        );
        foreach ($itensPedido as $itemPedido) {
            $idJogo = $itemPedido['id_jogo'];
            $quantidade = $itemPedido['quantidade'];
            $inserirItem->bind_param('iii', $pedidoId, $idJogo, $quantidade);
            $inserirItem->execute();
        }

        foreach ($estoquesBloqueados as $estoqueFinal) {
            $novoOnline = $estoqueFinal['estoque_online'];
            $novoFisico = $estoqueFinal['estoque_fisico'];
            $estoqueTotal = $novoOnline + $novoFisico;
            $idJogo = $estoqueFinal['id_jogo'];
            $atualizarEstoque->bind_param('iiii', $novoOnline, $novoFisico, $estoqueTotal, $idJogo);
            $atualizarEstoque->execute();
        }

        $conn->commit();
        $transacaoAberta = false;

        $alfabeto = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $bytesKey = random_bytes(12);
        $key = '';
        for ($indice = 0; $indice < 12; $indice++) {
            $key .= $alfabeto[ord($bytesKey[$indice]) % strlen($alfabeto)];
        }
        $_SESSION['pedido_sucesso'] = [
            'pedido' => $pedidoId,
            'key' => 'ABYSS-' . implode('-', str_split($key, 4)),
            'total' => $totalPedido,
        ];
        $_SESSION['carrinho'] = [];
        unset($_SESSION['cupom']);
        header('Location: ./pagamento.php?sucesso=1');
        exit;
    } catch (Throwable $erro) {
        if ($transacaoAberta) {
            $conn->rollback();
        }
        error_log('Falha ao finalizar pedido: ' . $erro->getMessage());
        $_SESSION['erro_pagamento'] = $erro instanceof RuntimeException
            ? $erro->getMessage()
            : 'Não foi possível registrar o pedido. Tente novamente.';
        header('Location: ./pagamento.php');
        exit;
    }
}

$e = static fn ($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#191818">
    <title>Pagamento PIX | Abyss</title>
    <link rel="icon" type="image/png" href="./imagens/logo.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="./css/pagamento.css">
</head>
<body>
    <main class="pagina-pagamento">
        <header class="cabecalho-pagamento">
            <a class="marca-abyss" href="./catalogo.php" aria-label="Abyss, início">
                <img src="./imagens/logo.png" alt="">
                <span>Abyss</span>
            </a>
            <p>Pagamento seguro <span aria-hidden="true">·</span> PIX</p>
        </header>

        <?php if ($erroPagamento !== ''): ?>
            <p class="erro-pagamento" role="alert"><?= $e($erroPagamento) ?></p>
        <?php endif; ?>
        <?php if ($resumo['frete'] === null): ?>
            <p class="erro-pagamento" role="alert">Cadastre um CEP válido no <a href="./perfil.php#editar-perfil">perfil</a> para calcular a entrega física.</p>
        <?php endif; ?>
        <?php foreach ($errosEstoque as $erroEstoque): ?>
            <p class="erro-pagamento" role="alert"><?= $e($erroEstoque) ?> <a href="./Carrinho-nv.php">Revise o carrinho</a>.</p>
        <?php endforeach; ?>

        <section class="painel-pix" id="etapa-pix" aria-labelledby="titulo-pix" <?= $pedidoSucesso ? 'hidden' : '' ?>>
            <p class="etapa">PAGAMENTO PIX</p>
            <h1 id="titulo-pix">Confirme seu pedido</h1>
            <p class="instrucao">
                QR demonstrativo ·
                <?= $temItemFisico ? 'frete calculado pelo CEP do perfil ' . $e($cepFormatado) : 'seu pedido não possui itens físicos' ?>.
            </p>
            <div class="resumo-pagamento">
                <span>Subtotal <?= carrinhoDinheiro($resumo['subtotal']) ?></span>
                <span>Desconto <?= carrinhoDinheiro($resumo['desconto']) ?></span>
                <span>Frete <?= $resumo['frete'] === null ? 'CEP necessário' : carrinhoDinheiro($resumo['frete']) ?></span>
                <strong>Total <?= carrinhoDinheiro($resumo['total']) ?></strong>
            </div>
            <div class="cartao-qr">
                <span class="selo-demo">DEMONSTRAÇÃO</span>
                <canvas class="pix-qr" id="pix-qr" width="232" height="232" role="img" aria-label="QR Code PIX demonstrativo"></canvas>
                <div class="marca-pix"><img src="./imagens/pix.png" alt="PIX"></div>
                <p class="rotulo-qr">QR Code PIX</p>
                <form method="post" id="form-confirmar-pagamento">
                    <input type="hidden" name="csrf_token" value="<?= $e($_SESSION['csrf_pagamento']) ?>">
                    <button class="botao-simular" id="simular-pagamento" type="submit" name="confirmar_pagamento" value="1" <?= $errosEstoque || $resumo['frete'] === null ? 'disabled' : '' ?>>Simular pagamento e finalizar</button>
                </form>
            </div>
            <a class="voltar-checkout" href="./finalizar.php">Voltar ao pedido</a>
        </section>
        <section class="painel-carregando" id="etapa-carregando" aria-live="polite" aria-busy="true" hidden>
            <span class="indicador-carregamento" aria-hidden="true"></span>
            <h1>Confirmando pagamento</h1>
            <p>Aguarde enquanto preparamos sua key digital.</p>
        </section>

        <section class="painel-sucesso" id="etapa-sucesso" aria-labelledby="titulo-sucesso" aria-live="polite" <?= $pedidoSucesso ? '' : 'hidden' ?>>
            <div class="icone-sucesso" aria-hidden="true">✓</div>
            <p class="etapa">PEDIDO CONCLUÍDO</p>
            <h1 id="titulo-sucesso">Pedido confirmado!</h1>
            <p class="texto-sucesso">Pedido #<?= (int) ($pedidoSucesso['pedido'] ?? 0) ?> registrado. Total pago: <?= carrinhoDinheiro((float) ($pedidoSucesso['total'] ?? 0)) ?>.</p>

            <div class="cartao-key">
                <span class="rotulo-key">CÓDIGO DEMONSTRATIVO</span>
                <strong id="key-gerada"><?= $e($pedidoSucesso['key'] ?? '') ?></strong>
                <p>Este pagamento é uma demonstração. O pedido e o estoque foram registrados.</p>
            </div>

            <a class="botao-inicio" href="./catalogo.php">Voltar para a loja</a>
        </section>

        <p class="rodape-pagamento">Abyss Launcher <span>·</span> Seus dados são protegidos durante a compra.</p>
    </main>

    <script>
        (() => {
            const canvases = document.querySelectorAll('.pix-qr');
            const tamanho = 29;
            const matriz = Array.from({ length: tamanho }, () => Array(tamanho).fill(false));
            const reservado = Array.from({ length: tamanho }, () => Array(tamanho).fill(false));

            function marcador(inicioX, inicioY) {
                for (let y = -1; y <= 7; y++) {
                    for (let x = -1; x <= 7; x++) {
                        const px = inicioX + x;
                        const py = inicioY + y;
                        if (px < 0 || py < 0 || px >= tamanho || py >= tamanho) continue;
                        reservado[py][px] = true;
                        matriz[py][px] = x >= 0 && x <= 6 && y >= 0 && y <= 6 &&
                            (x === 0 || x === 6 || y === 0 || y === 6 || (x >= 2 && x <= 4 && y >= 2 && y <= 4));
                    }
                }
            }

            marcador(0, 0);
            marcador(tamanho - 7, 0);
            marcador(0, tamanho - 7);
            for (let y = 0; y < tamanho; y++) {
                for (let x = 0; x < tamanho; x++) {
                    if (!reservado[y][x]) matriz[y][x] = Math.random() > .52;
                }
            }

            canvases.forEach((canvas) => {
                const contexto = canvas.getContext('2d');
                contexto.fillStyle = '#fff';
                contexto.fillRect(0, 0, canvas.width, canvas.height);
                contexto.fillStyle = '#201b25';
                const margem = 0;
                const moduloCanvas = canvas.width / tamanho;
                for (let y = 0; y < tamanho; y++) {
                    for (let x = 0; x < tamanho; x++) {
                        if (matriz[y][x]) contexto.fillRect(margem + x * moduloCanvas, margem + y * moduloCanvas, moduloCanvas, moduloCanvas);
                    }
                }
            });

            const formConfirmar = document.getElementById('form-confirmar-pagamento');
            formConfirmar.addEventListener('submit', (evento) => {
                evento.preventDefault();
                const etapaPix = document.getElementById('etapa-pix');
                const etapaCarregando = document.getElementById('etapa-carregando');
                const botao = document.getElementById('simular-pagamento');
                botao.disabled = true;
                etapaPix.hidden = true;
                etapaCarregando.hidden = false;
                window.scrollTo({ top: 0, behavior: 'smooth' });
                window.setTimeout(() => formConfirmar.submit(), 800);
            });
        })();
    </script>
</body>
</html>
