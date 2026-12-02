<?php
require __DIR__ . '/data/auth.php';
require_once __DIR__ . '/data/pdo.php';

$pedidoId = filter_var($_GET['pedido'] ?? null, FILTER_VALIDATE_INT);
if ($pedidoId === false || $pedidoId < 1) {
    http_response_code(400);
    exit('Pedido inválido.');
}

$pdo = abyssPdo();
$buscarPedido = $pdo->prepare(
    'SELECT p.id_pedido, p.data_pedido, p.valor_total, p.status_pagamento, p.motivo_recusa
     FROM pedidos p
     WHERE p.id_pedido=:pedido AND p.id_usuario=:usuario
     LIMIT 1'
);
$buscarPedido->execute([
    'pedido' => $pedidoId,
    'usuario' => (int) $_SESSION['usuario_id'],
]);
$pedido = $buscarPedido->fetch();
if (!$pedido) {
    http_response_code(404);
    exit('Pedido não encontrado.');
}

$buscarItens = $pdo->prepare(
    'SELECT j.nome, i.quantidade, i.tipo, i.condicao, i.plataforma, i.preco_unitario
     FROM itens_pedido i
     INNER JOIN jogos j ON j.id_jogo=i.id_jogo
     WHERE i.id_pedido=:pedido
     ORDER BY i.id_itens_pedido'
);
$buscarItens->execute(['pedido' => $pedidoId]);
$itensPedido = $buscarItens->fetchAll();
$temMidiaFisica = false;
foreach ($itensPedido as $itemPedido) {
    if ($itemPedido['tipo'] === 'fisico') {
        $temMidiaFisica = true;
        break;
    }
}
$e = static fn ($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
$moeda = static fn ($valor): string => 'R$ ' . number_format((float) $valor, 2, ',', '.');
$statusPedido = [
    'aguardando_pagamento' => 'Aguardando aprovação manual',
    'pago' => 'Pagamento aprovado',
    'recusado' => 'Pagamento recusado',
];
$status = (string) $pedido['status_pagamento'];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#191818">
    <title>Pedido #<?= (int) $pedido['id_pedido'] ?> | Abyss</title>
    <link rel="icon" type="image/png" href="./imagens/logo.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="./css/pagamento.css">
</head>
<body>
    <main class="pagina-pagamento">
        <header class="cabecalho-pagamento">
            <a class="marca-abyss" href="./index.php" aria-label="Abyss, início">
                <img src="./imagens/logo.png" alt="">
                <span>Abyss</span>
            </a>
            <a class="link-historico-pagamento" href="./biblioteca.php#compras">Biblioteca</a>
        </header>

        <section class="painel-pedido" aria-labelledby="titulo-pedido">
            <p class="etapa">PEDIDO #<?= (int) $pedido['id_pedido'] ?></p>
            <h1 id="titulo-pedido"><?= $temMidiaFisica ? 'Acompanhe seu pedido' : 'Acompanhe seu pagamento' ?></h1>
            <p class="instrucao">Criado em <?= $e(date('d/m/Y H:i', strtotime((string) $pedido['data_pedido']))) ?></p>

            <div class="status-pagamento status-<?= $e($status) ?>" role="status">
                <strong><?= $e($statusPedido[$status] ?? 'Status desconhecido') ?></strong>
                <?php if ($status === 'aguardando_pagamento'): ?>
                    <p>Seu pedido está aguardando a validação manual do administrador.<?php if (!$temMidiaFisica): ?> A leitura do QR demonstrativo não confirma pagamento nem libera keys.<?php endif; ?></p>
                <?php elseif ($status === 'pago'): ?>
                    <p><?= $temMidiaFisica ? 'O administrador aprovou o pedido. A mídia física seguirá para a etapa de envio.' : 'O administrador aprovou o pedido. Os jogos digitais e suas keys já estão disponíveis na sua biblioteca.' ?></p>
                <?php else: ?>
                    <p><?= $temMidiaFisica ? 'Este pedido foi recusado. Consulte o motivo ou fale com o suporte.' : 'Este pedido foi recusado e nenhuma key foi liberada. Consulte o motivo ou fale com o suporte.' ?></p>
                <?php endif; ?>
            </div>

            <?php if ($temMidiaFisica): ?>
                <section class="acompanhamento-entrega" aria-label="Acompanhamento do pedido físico">
                    <strong>Pedido de mídia física recebido</strong>
                    <p><?php if ($status === 'aguardando_pagamento'): ?>
                        Aguardando aprovação manual. O envio começa após a validação do administrador.
                    <?php elseif ($status === 'pago'): ?>
                        Aprovação concluída. Seu pedido seguirá para envio.
                    <?php else: ?>
                        O pedido não seguirá para envio enquanto estiver recusado.
                    <?php endif; ?></p>
                </section>
            <?php endif; ?>

            <section class="itens-pedido-pagamento" aria-labelledby="titulo-itens-pedido">
                <h2 id="titulo-itens-pedido">Itens do pedido</h2>
                <?php foreach ($itensPedido as $item): ?>
                    <div class="linha-item-pagamento">
                        <div>
                            <strong><?= $e($item['nome']) ?></strong>
                            <span><?= (int) $item['quantidade'] ?> × <?= $e($item['tipo'] === 'digital' ? 'Online' : 'Físico') ?><?= $item['condicao'] ? ' · ' . $e($item['condicao']) : '' ?></span>
                        </div>
                        <strong><?= $e($moeda((float) $item['preco_unitario'] * (int) $item['quantidade'])) ?></strong>
                    </div>
                <?php endforeach; ?>
            </section>

            <div class="resumo-pagamento">
                <span>Valor do pedido <strong><?= $e($moeda($pedido['valor_total'])) ?></strong></span>
            </div>

            <?php if ($status === 'aguardando_pagamento'): ?>
                <section class="pix-demonstrativo" aria-labelledby="titulo-pix">
                    <span class="selo-demo">PAGAMENTO VIA PIX</span>
                    <h2 id="titulo-pix">Leia o QR Code para pagar</h2>
                    <img
                        class="pix-qr"
                        src="./imagens/qr-code.jpg"
                        alt="QR Code Pix para o pedido <?= (int) $pedido['id_pedido'] ?>"
                    >
                    <p>Após o pagamento, aguarde a aprovação manual do administrador. A leitura do QR Code não aprova o pedido automaticamente.</p>
                </section>
            <?php elseif ($status === 'recusado' && $pedido['motivo_recusa']): ?>
                <p class="motivo-recusa-pagamento"><strong>Motivo da recusa:</strong> <?= $e($pedido['motivo_recusa']) ?></p>
            <?php endif; ?>

            <div class="acoes-pedido">
                <?php if ($status === 'pago'): ?>
                    <a class="botao-inicio" href="./biblioteca.php">Abrir biblioteca</a>
                <?php endif; ?>
                <a class="link-historico-pagamento" href="./biblioteca.php#compras">Voltar à biblioteca</a>
            </div>
        </section>

        <p class="rodape-pagamento">Abyss Launcher <span>·</span> Pedidos validados manualmente.</p>
    </main>
</body>
</html>
