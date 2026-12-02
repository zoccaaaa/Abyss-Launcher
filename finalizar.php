<?php
require './data/auth.php';
require_once __DIR__ . '/data/inventario.php';
require_once __DIR__ . '/data/carrinho.php';
require_once __DIR__ . '/data/pdo.php';
require_once __DIR__ . '/data/pagamentos.php';
inventarioSemear($conn);
$pdoCupons = abyssPdo();
cuponsPreparar($pdoCupons);

$itensCarrinho = is_array($_SESSION['carrinho'] ?? null) ? $_SESSION['carrinho'] : [];
if (!$itensCarrinho) {
    header('Location: ./Carrinho-nv.php');
    exit;
}
$temMidiaFisica = false;
foreach ($itensCarrinho as $itemCarrinho) {
    if (is_array($itemCarrinho) && ($itemCarrinho['tipo'] ?? '') === 'fisico') {
        $temMidiaFisica = true;
        break;
    }
}

$erroCheckout = $_SESSION['erro_checkout'] ?? '';
unset($_SESSION['erro_checkout']);
$csrfCheckout = $_SESSION['csrf_checkout'] ?? '';
if (!is_string($csrfCheckout) || $csrfCheckout === '') {
    $_SESSION['csrf_checkout'] = bin2hex(random_bytes(32));
}
$mensagemCupomCheckout = is_string($_SESSION['mensagem_cupom_checkout'] ?? null)
    ? $_SESSION['mensagem_cupom_checkout']
    : '';
unset($_SESSION['mensagem_cupom_checkout']);

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && in_array($_POST['acao'] ?? '', ['aplicar_cupom', 'remover_cupom'], true)
) {
    $csrfRecebido = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    if (!hash_equals($_SESSION['csrf_checkout'], $csrfRecebido)) {
        $_SESSION['mensagem_cupom_checkout'] = 'Sua sessão expirou. Atualize a página e tente novamente.';
    } elseif (($_POST['acao'] ?? '') === 'aplicar_cupom') {
        $cupom = is_string($_POST['cupom'] ?? null) ? trim($_POST['cupom']) : '';
        if (carrinhoCupomValido($cupom, $pdoCupons)) {
            $_SESSION['cupom'] = strtolower(trim($cupom));
            $_SESSION['mensagem_cupom_checkout'] = 'Cupom ' . strtolower(trim($cupom)) . ' aplicado.';
        } else {
            unset($_SESSION['cupom']);
            $_SESSION['mensagem_cupom_checkout'] = 'Cupom inválido. Confira o código e tente novamente.';
        }
    } else {
        unset($_SESSION['cupom']);
        $_SESSION['mensagem_cupom_checkout'] = 'Cupom removido.';
    }

    header('Location: ./finalizar.php');
    exit;
}

$consultaPerfil = $conn->prepare('SELECT cep FROM usuarios WHERE id_usuario=? LIMIT 1');
$consultaPerfil->bind_param('i', $_SESSION['usuario_id']);
$consultaPerfil->execute();
$cepPerfil = (string) ($consultaPerfil->get_result()->fetch_assoc()['cep'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'criar_pedido') {
    $csrfRecebido = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    if (!hash_equals($_SESSION['csrf_checkout'], $csrfRecebido)) {
        $_SESSION['erro_checkout'] = 'Sua sessão expirou. Revise o pedido e tente novamente.';
        header('Location: ./finalizar.php');
        exit;
    }

    try {
        $pedidoId = pagamentosCriarPedido(
            abyssPdo(),
            (int) $_SESSION['usuario_id'],
            $itensCarrinho,
            is_string($_SESSION['cupom'] ?? null) ? $_SESSION['cupom'] : null,
            $cepPerfil
        );
        $_SESSION['carrinho'] = [];
        unset($_SESSION['cupom']);
        header('Location: ./pagamento.php?pedido=' . $pedidoId);
        exit;
    } catch (RuntimeException $erro) {
        $_SESSION['erro_checkout'] = $erro->getMessage();
    } catch (Throwable $erro) {
        error_log('Falha ao criar pedido pendente: ' . $erro->getMessage());
        $_SESSION['erro_checkout'] = 'Não foi possível registrar o pedido. Tente novamente.';
    }

    header('Location: ./finalizar.php');
    exit;
}

$resumo = carrinhoResumo($itensCarrinho, $_SESSION['cupom'] ?? null, $cepPerfil, $pdoCupons);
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

$podeContinuar = !$errosEstoque && $resumo['frete'] !== null;
$e = static fn ($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#191818">
    <title>Finalizar pedido | Abyss</title>
    <link rel="icon" type="image/png" href="./imagens/logo.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="./css/finalizar.css">
</head>
<body>
    <main class="pagina-finalizar">
        <div class="cabecalho-finalizar">
            <div>
                <p class="caminho">Carrinho <span aria-hidden="true">›</span> Finalizar pedido</p>
                <h1>Finalizar pedido</h1>
                <p class="subtitulo">Confira os itens, o endereço e o valor antes de pagar.</p>
            </div>
            <a class="voltar-carrinho" href="./Carrinho-nv.php">Voltar ao carrinho</a>
        </div>

        <?php foreach ($errosEstoque as $erroEstoque): ?>
            <p class="aviso-checkout" role="alert"><?= $e($erroEstoque) ?> <a href="./Carrinho-nv.php">Revise o carrinho</a>.</p>
        <?php endforeach; ?>

        <?php if ($erroCheckout !== ''): ?>
            <p class="aviso-checkout" role="alert"><?= $e($erroCheckout) ?></p>
        <?php endif; ?>

        <?php if ($resumo['frete'] === null): ?>
            <p class="aviso-checkout" role="alert">Cadastre um CEP válido no seu <a href="./perfil.php#editar-perfil">perfil</a> para calcular o frete dos itens físicos.</p>
        <?php endif; ?>

        <div class="checkout">
            <section class="itens-pedido" aria-labelledby="titulo-itens">
                <div class="titulo-secao">
                    <h2 id="titulo-itens">Itens do pedido</h2>
                    <span><?= count($itensCarrinho) ?> <?= count($itensCarrinho) === 1 ? 'produto' : 'produtos' ?></span>
                </div>

                <?php foreach ($itensCarrinho as $item): ?>
                    <?php
                    $imagem = trim((string) ($item['imagem'] ?? ''));
                    $fisico = ($item['tipo'] ?? '') === 'fisico';
                    ?>
                    <article class="item-checkout">
                        <img src="<?= $e($imagem !== '' ? $imagem : './imagens/logo.png') ?>" alt="Capa de <?= $e($item['titulo'] ?? 'jogo') ?>">
                        <div class="dados-item">
                            <p class="rotulo-item"><?= $fisico ? 'Mídia física' : 'Código digital' ?> · <?= $e($item['plataforma'] ?? '') ?></p>
                            <h3><?= $e($item['titulo'] ?? 'Jogo') ?></h3>
                            <?php if (!empty($item['condicao'])): ?><span class="tipo-midia"><?= $e($item['condicao']) ?></span><?php endif; ?>
                            <p class="preco-item"><?= carrinhoDinheiro((float) ($item['preco'] ?? 0) * max(1, (int) ($item['qtd'] ?? 1))) ?></p>
                        </div>
                        <span class="quantidade-item">Qtd. <?= max(1, (int) ($item['qtd'] ?? 1)) ?></span>
                    </article>
                <?php endforeach; ?>

                <section class="pagamento" aria-labelledby="titulo-endereco">
                    <div class="titulo-secao">
                        <h2 id="titulo-endereco">Entrega</h2>
                        <span><?= $resumo['frete'] === 0.0 ? 'Somente digital' : 'Calculada pelo CEP' ?></span>
                    </div>
                    <?php if ($resumo['frete'] === 0.0): ?>
                        <p class="endereco-checkout">Seus itens são digitais. Não há cobrança de frete.</p>
                    <?php else: ?>
                        <p class="endereco-checkout">CEP do perfil: <strong><?= $e(preg_replace('/^(\d{5})(\d{3})$/', '$1-$2', preg_replace('/\D/', '', $cepPerfil))) ?></strong></p>
                        <p class="endereco-checkout">Frete estimado para essa faixa de CEP: <strong><?= carrinhoDinheiro((float) $resumo['frete']) ?></strong></p>
                        <a class="editar-endereco" href="./perfil.php#editar-perfil">Atualizar endereço do perfil</a>
                    <?php endif; ?>
                </section>
            </section>

            <aside class="resumo-pedido" aria-labelledby="titulo-resumo">
                <h2 id="titulo-resumo">Resumo do pedido</h2>
                <form method="post" action="./finalizar.php" class="form-cupom-checkout">
                    <input type="hidden" name="csrf_token" value="<?= $e($_SESSION['csrf_checkout']) ?>">
                    <input type="hidden" name="acao" value="aplicar_cupom">
                    <label for="cupom-checkout">Cupom de desconto</label>
                    <div class="campo-cupom-checkout">
                        <input id="cupom-checkout" name="cupom" type="text" placeholder="Digite seu cupom" autocomplete="off" value="<?= $resumo['cupom_aplicado'] ? $e($_SESSION['cupom'] ?? '') : '' ?>">
                        <button type="submit">Aplicar</button>
                    </div>
                </form>
                <?php if ($mensagemCupomCheckout !== ''): ?>
                    <p class="mensagem-cupom-checkout" role="status"><?= $e($mensagemCupomCheckout) ?></p>
                <?php endif; ?>
                <?php if ($resumo['cupom_aplicado']): ?>
                    <form method="post" action="./finalizar.php" class="remover-cupom-checkout">
                        <input type="hidden" name="csrf_token" value="<?= $e($_SESSION['csrf_checkout']) ?>">
                        <input type="hidden" name="acao" value="remover_cupom">
                        <span>Cupom <?= $e($_SESSION['cupom'] ?? '') ?> aplicado</span>
                        <button type="submit">Remover</button>
                    </form>
                <?php endif; ?>
                <dl class="valores-pedido">
                    <div><dt>Subtotal</dt><dd><?= carrinhoDinheiro($resumo['subtotal']) ?></dd></div>
                    <div><dt>Desconto<?= $resumo['cupom_aplicado'] ? ' · ' . $e($_SESSION['cupom'] ?? '') : '' ?></dt><dd><?= carrinhoDinheiro($resumo['desconto']) ?></dd></div>
                    <div><dt>Frete</dt><dd><?= $resumo['frete'] === null ? 'CEP necessário' : carrinhoDinheiro($resumo['frete']) ?></dd></div>
                </dl>

                <div class="total-pedido"><span>Total a pagar</span><strong><?= carrinhoDinheiro($resumo['total']) ?></strong></div>
                <?php if ($podeContinuar): ?>
                    <form method="post" action="./finalizar.php">
                        <input type="hidden" name="csrf_token" value="<?= $e($_SESSION['csrf_checkout']) ?>">
                        <input type="hidden" name="acao" value="criar_pedido">
                        <button class="confirmar-pedido" type="submit"><?= $temMidiaFisica ? 'Registrar pedido e acompanhar aprovação' : 'Criar pedido e ver PIX demonstrativo' ?> <span aria-hidden="true">›</span></button>
                    </form>
                <?php else: ?>
                    <a class="confirmar-pedido checkout-indisponivel" href="<?= $resumo['frete'] === null ? './perfil.php#editar-perfil' : './Carrinho-nv.php' ?>">Corrigir antes de continuar</a>
                <?php endif; ?>
                <p class="nota-seguranca"><span aria-hidden="true">◇</span> Seus dados são protegidos durante toda a compra.</p>
            </aside>
        </div>
    </main>
</body>
</html>
