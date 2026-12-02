<?php
require './data/auth.php';
require_once __DIR__ . '/data/inventario.php';
require_once __DIR__ . '/data/carrinho.php';
require_once __DIR__ . '/data/pdo.php';
inventarioSemear($conn);
$pdoCupons = abyssPdo();
cuponsPreparar($pdoCupons);

if (empty($_SESSION['csrf_carrinho'])) {
    $_SESSION['csrf_carrinho'] = bin2hex(random_bytes(32));
}

$mensagemCarrinho = $_SESSION['carrinho_mensagem'] ?? '';
unset($_SESSION['carrinho_mensagem']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    if (!hash_equals($_SESSION['csrf_carrinho'], $csrf)) {
        $_SESSION['carrinho_mensagem'] = 'Sua sessão expirou. Atualize a página e tente novamente.';
    } else {
        $acao = is_string($_POST['acao'] ?? null) ? $_POST['acao'] : '';
        $chave = is_string($_POST['chave'] ?? null) ? $_POST['chave'] : '';

        if ($acao === 'remover' && isset($_SESSION['carrinho'][$chave])) {
            unset($_SESSION['carrinho'][$chave]);
            $_SESSION['carrinho_mensagem'] = 'Item removido do carrinho.';
        } elseif ($acao === 'atualizar' && isset($_SESSION['carrinho'][$chave])) {
            $quantidade = filter_var($_POST['quantidade'] ?? null, FILTER_VALIDATE_INT);
            $item = $_SESSION['carrinho'][$chave];
            $linha = inventarioBuscar($conn, (string) ($item['id'] ?? ''));
            $estoque = !$linha || (int) $linha['ativo'] !== 1
                ? 0
                : (($item['tipo'] ?? '') === 'digital'
                    ? (int) $linha['estoque_online']
                    : (int) $linha['estoque_fisico']);
            $quantidadeOutros = carrinhoQuantidadeTipo(
                $_SESSION['carrinho'],
                (string) ($item['id'] ?? ''),
                (string) ($item['tipo'] ?? ''),
                $chave
            );

            if ($quantidade === false || $quantidade < 1) {
                $_SESSION['carrinho_mensagem'] = 'Informe uma quantidade válida.';
            } elseif ($estoque < 1) {
                $_SESSION['carrinho_mensagem'] = 'Este jogo está sem estoque e não pode permanecer no carrinho.';
                unset($_SESSION['carrinho'][$chave]);
            } elseif ($quantidade + $quantidadeOutros > $estoque) {
                $_SESSION['carrinho_mensagem'] = 'A quantidade solicitada excede o estoque disponível.';
            } else {
                $_SESSION['carrinho'][$chave]['qtd'] = $quantidade;
                $_SESSION['carrinho_mensagem'] = 'Quantidade atualizada.';
            }
        } elseif ($acao === 'aplicar_cupom') {
            $cupom = is_string($_POST['cupom'] ?? null) ? trim($_POST['cupom']) : '';
            if (carrinhoCupomValido($cupom, $pdoCupons)) {
                $_SESSION['cupom'] = strtolower(trim($cupom));
                $_SESSION['carrinho_mensagem'] = 'Cupom ' . strtolower(trim($cupom)) . ' aplicado.';
            } else {
                unset($_SESSION['cupom']);
                $_SESSION['carrinho_mensagem'] = 'Cupom inválido. Confira o código e tente novamente.';
            }
        } elseif ($acao === 'remover_cupom') {
            unset($_SESSION['cupom']);
            $_SESSION['carrinho_mensagem'] = 'Cupom removido.';
        }
    }

    header('Location: ./Carrinho-nv.php');
    exit;
}

$itensCarrinho = is_array($_SESSION['carrinho'] ?? null) ? $_SESSION['carrinho'] : [];
$consultaCep = $conn->prepare('SELECT cep FROM usuarios WHERE id_usuario=? LIMIT 1');
$consultaCep->bind_param('i', $_SESSION['usuario_id']);
$consultaCep->execute();
$cepPerfil = (string) ($consultaCep->get_result()->fetch_assoc()['cep'] ?? '');
$resumo = carrinhoResumo($itensCarrinho, $_SESSION['cupom'] ?? null, $cepPerfil, $pdoCupons);
$e = static fn ($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#191818">
    <title>Carrinho | Abyss</title>
    <link rel="icon" type="image/png" href="./imagens/logo.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="./css/header.css">
    <link rel="stylesheet" href="./css/carrinho-nv.css">
</head>
<body>
    <?php require './view/header.php'; ?>

    <main class="pagina-carrinho-nv">
        <header class="cabecalho-carrinho">
            <div>
                <p class="etiqueta-carrinho">SUA LOJA, SUA JORNADA</p>
                <h1>Meu carrinho</h1>
                <p>Revise seus jogos e escolha como quer continuar.</p>
            </div>
            <a class="continuar-comprando" href="./catalogo.php">Continuar comprando <span aria-hidden="true">→</span></a>
        </header>

        <?php if ($mensagemCarrinho !== ''): ?>
            <p class="mensagem-carrinho" role="status"><?= $e($mensagemCarrinho) ?></p>
        <?php endif; ?>

        <?php if (!$itensCarrinho): ?>
            <section class="carrinho-vazio" aria-labelledby="titulo-carrinho-vazio">
                <div class="icone-carrinho-vazio" aria-hidden="true">◇</div>
                <h2 id="titulo-carrinho-vazio">Seu carrinho está esperando por você</h2>
                <p>Explore o catálogo e adicione seus próximos jogos favoritos.</p>
                <a class="botao-carrinho-principal" href="./catalogo.php">Explorar catálogo</a>
            </section>
        <?php else: ?>
            <div class="layout-carrinho">
                <section class="lista-carrinho" aria-label="Itens do carrinho">
                    <div class="titulo-lista-carrinho">
                        <h2>Seus jogos</h2>
                        <span><?= count($itensCarrinho) ?> <?= count($itensCarrinho) === 1 ? 'item' : 'itens' ?></span>
                    </div>

                    <?php foreach ($itensCarrinho as $chave => $item): ?>
                        <?php
                        $linhaInventario = inventarioBuscar($conn, (string) ($item['id'] ?? ''));
                        $estoque = !$linhaInventario || (int) $linhaInventario['ativo'] !== 1
                            ? 0
                            : (($item['tipo'] ?? '') === 'digital'
                                ? (int) $linhaInventario['estoque_online']
                                : (int) $linhaInventario['estoque_fisico']);
                        $imagem = trim((string) ($item['imagem'] ?? ''));
                        ?>
                        <article class="produto-carrinho">
                            <img class="produto-imagem" src="<?= $e($imagem !== '' ? $imagem : './imagens/logo.png') ?>" alt="Capa de <?= $e($item['titulo'] ?? 'jogo') ?>">
                            <div class="produto-detalhes">
                                <span class="produto-formato"><?= ($item['tipo'] ?? '') === 'digital' ? 'CÓDIGO DIGITAL' : 'MÍDIA FÍSICA' ?></span>
                                <h3><?= $e($item['titulo'] ?? 'Jogo') ?></h3>
                                <p><?= $e($item['plataforma'] ?? '') ?><?= !empty($item['condicao']) ? ' · ' . $e($item['condicao']) : '' ?></p>
                                <strong class="preco-unitario"><?= carrinhoDinheiro((float) ($item['preco'] ?? 0)) ?></strong>
                            </div>
                            <div class="produto-acoes">
                                <form method="post" class="form-quantidade">
                                    <input type="hidden" name="csrf_token" value="<?= $e($_SESSION['csrf_carrinho']) ?>">
                                    <input type="hidden" name="acao" value="atualizar">
                                    <input type="hidden" name="chave" value="<?= $e($chave) ?>">
                                    <label for="qtd-<?= (int) ($linhaInventario['id_jogo'] ?? 0) ?>-<?= $e(substr(hash('sha256', (string) $chave), 0, 6)) ?>">Qtd.</label>
                                    <input
                                        id="qtd-<?= (int) ($linhaInventario['id_jogo'] ?? 0) ?>-<?= $e(substr(hash('sha256', (string) $chave), 0, 6)) ?>"
                                        type="number" name="quantidade" min="1" max="<?= $estoque ?>"
                                        value="<?= max(1, (int) ($item['qtd'] ?? 1)) ?>" required>
                                </form>
                                <form method="post">
                                    <input type="hidden" name="csrf_token" value="<?= $e($_SESSION['csrf_carrinho']) ?>">
                                    <input type="hidden" name="acao" value="remover">
                                    <input type="hidden" name="chave" value="<?= $e($chave) ?>">
                                    <button type="submit" class="botao-remover">Remover</button>
                                </form>
                            </div>
                            <strong class="subtotal-produto"><?= carrinhoDinheiro((float) ($item['preco'] ?? 0) * max(1, (int) ($item['qtd'] ?? 1))) ?></strong>
                        </article>
                    <?php endforeach; ?>
                </section>

                <aside class="resumo-carrinho" aria-labelledby="titulo-resumo-carrinho">
                    <h2 id="titulo-resumo-carrinho">Resumo do pedido</h2>
                    <form method="post" class="form-cupom">
                        <input type="hidden" name="csrf_token" value="<?= $e($_SESSION['csrf_carrinho']) ?>">
                        <input type="hidden" name="acao" value="aplicar_cupom">
                        <label for="cupom">Cupom de desconto</label>
                        <div class="campo-cupom">
                            <input id="cupom" name="cupom" type="text" placeholder="Digite seu cupom" autocomplete="off" value="<?= !empty($resumo['cupom_aplicado']) ? $e($_SESSION['cupom'] ?? '') : '' ?>">
                            <button type="submit">Aplicar</button>
                        </div>
                    </form>
                    <?php if (!empty($resumo['cupom_aplicado'])): ?>
                        <form method="post" class="remover-cupom">
                            <input type="hidden" name="csrf_token" value="<?= $e($_SESSION['csrf_carrinho']) ?>">
                            <input type="hidden" name="acao" value="remover_cupom">
                            <span>Cupom <?= $e($_SESSION['cupom'] ?? '') ?> aplicado</span>
                            <button type="submit">Remover</button>
                        </form>
                    <?php endif; ?>
                    <dl class="valores-carrinho">
                        <div><dt>Subtotal</dt><dd><?= carrinhoDinheiro($resumo['subtotal']) ?></dd></div>
                        <div><dt>Desconto</dt><dd class="valor-desconto">− <?= carrinhoDinheiro($resumo['desconto']) ?></dd></div>
                        <div>
                            <dt>Frete</dt>
                            <dd>
                                <?php if ($resumo['frete'] === null): ?>
                                    <a href="./perfil.php">Cadastre seu CEP</a>
                                <?php else: ?>
                                    <?= carrinhoDinheiro($resumo['frete']) ?>
                                <?php endif; ?>
                            </dd>
                        </div>
                    </dl>
                    <div class="total-carrinho"><span>Total</span><strong><?= carrinhoDinheiro($resumo['total']) ?></strong></div>
                    <p class="frete-nota">O frete de itens físicos é estimado pelo CEP cadastrado no seu perfil.</p>
                    <a class="botao-carrinho-principal" href="./finalizar.php">Finalizar pedido <span aria-hidden="true">→</span></a>
                    <p class="seguranca-carrinho"><span aria-hidden="true">◆</span> Compra protegida pela Abyss</p>
                </aside>
            </div>
        <?php endif; ?>
    </main>
    <script>
        document.querySelectorAll('.form-quantidade input[name="quantidade"]').forEach((input) => {
            input.addEventListener('change', () => {
                if (!input.form || !input.reportValidity()) return;
                if (typeof input.form.requestSubmit === 'function') {
                    input.form.requestSubmit();
                } else {
                    input.form.submit();
                }
            });
        });
    </script>
</body>
</html>
