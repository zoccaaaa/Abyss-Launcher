<?php
require __DIR__ . '/data/auth.php';
require_once __DIR__ . '/data/pdo.php';

$pdo = abyssPdo();
$usuarioId = (int) $_SESSION['usuario_id'];
$consulta = $pdo->prepare(
    "SELECT i.id_itens_pedido, p.id_pedido, p.data_pedido, i.tipo, i.condicao, i.plataforma,
            i.quantidade, i.preco_unitario, j.slug, j.nome, j.imagem, j.genero, j.plataformas,
            k.id_chave
     FROM pedidos p
     INNER JOIN itens_pedido i ON i.id_pedido=p.id_pedido
     INNER JOIN jogos j ON j.id_jogo=i.id_jogo
     LEFT JOIN chaves_jogo k ON k.id_item_pedido=i.id_itens_pedido
          AND k.id_usuario=:usuario_keys AND k.status='liberada'
     WHERE p.id_usuario=:usuario AND p.status_pagamento='pago'
     ORDER BY p.data_pedido DESC, i.id_itens_pedido DESC, k.id_chave"
);
$consulta->execute(['usuario_keys' => $usuarioId, 'usuario' => $usuarioId]);
$meus = [];
foreach ($consulta->fetchAll() as $linha) {
    $itemId = (int) $linha['id_itens_pedido'];
    if (!isset($meus[$itemId])) {
        $meus[$itemId] = [
            'item_id' => $itemId,
            'pedido_id' => (int) $linha['id_pedido'],
            'nome' => $linha['nome'],
            'slug' => $linha['slug'],
            'imagem' => $linha['imagem'],
            'genero' => $linha['genero'],
            'plataformas' => $linha['plataformas'],
            'tipo' => $linha['tipo'],
            'condicao' => $linha['condicao'],
            'plataforma' => $linha['plataforma'],
            'quantidade' => (int) $linha['quantidade'],
            'preco' => $linha['preco_unitario'] === null ? null : (float) $linha['preco_unitario'],
            'data' => $linha['data_pedido'],
            'chaves' => [],
        ];
    }
    if ($linha['id_chave'] !== null) {
        $meus[$itemId]['chaves'][] = (int) $linha['id_chave'];
    }
}

$consultaPedidos = $pdo->prepare(
    "SELECT p.id_pedido, p.data_pedido, p.valor_total, p.status_pagamento, p.motivo_recusa,
            (SELECT GROUP_CONCAT(CONCAT(j.nome, ' ×', i.quantidade) ORDER BY i.id_itens_pedido SEPARATOR ', ')
             FROM itens_pedido i
             INNER JOIN jogos j ON j.id_jogo=i.id_jogo
             WHERE i.id_pedido=p.id_pedido) AS jogos,
            EXISTS(SELECT 1 FROM itens_pedido fisico
                   WHERE fisico.id_pedido=p.id_pedido AND fisico.tipo='fisico') AS possui_fisico
     FROM pedidos p
     WHERE p.id_usuario=:usuario
     ORDER BY p.data_pedido DESC, p.id_pedido DESC"
);
$consultaPedidos->execute(['usuario' => $usuarioId]);
$pedidos = $consultaPedidos->fetchAll();

$ordens = [
    'recent' => static fn (array $a, array $b): int => strcmp((string) $b['data'], (string) $a['data']),
    'name' => static fn (array $a, array $b): int => strcasecmp((string) $a['nome'], (string) $b['nome']),
    'value' => static fn (array $a, array $b): int => (($b['preco'] ?? 0) * $b['quantidade']) <=> (($a['preco'] ?? 0) * $a['quantidade']),
];
$ordenacao = isset($_GET['ordem']) && is_string($_GET['ordem']) && isset($ordens[$_GET['ordem']])
    ? $_GET['ordem']
    : 'recent';
uasort($meus, $ordens[$ordenacao]);
$totalJogos = array_sum(array_map(
    static fn (array $item): int => $item['quantidade'],
    $meus
));
$investido = array_sum(array_map(
    static fn (array $item): float => $item['preco'] === null ? 0.0 : $item['preco'] * $item['quantidade'],
    $meus
));
$e = static fn ($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
$moeda = static fn ($valor): string => 'R$ ' . number_format((float) $valor, 2, ',', '.');
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Biblioteca | Abyss</title>
    <link rel="icon" type="image/png" href="./imagens/logo.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="./css/header.css">
    <link rel="stylesheet" href="./css/footer.css">
    <link rel="stylesheet" href="./css/biblioteca.css">
</head>
<body>
<?php require './view/header.php'; ?>
<main class="biblioteca-container">
    <section class="biblioteca-hero">
        <div>
            <p class="biblioteca-kicker">SUA COLEÇÃO DIGITAL</p>
            <h1>Minha Biblioteca</h1>
            <p>Seus jogos aprovados, reunidos em um só lugar.</p>
        </div>
        <a class="biblioteca-link-compras" href="#compras">Histórico de compras</a>
    </section>

    <section class="biblioteca-stats" aria-label="Resumo da biblioteca">
        <div><span>Jogos na biblioteca</span><strong><?= $totalJogos ?></strong></div>
        <div><span>Total investido em jogos</span><strong><?= $e($moeda($investido)) ?></strong></div>
        <div><span>Última atualização</span><strong><?= $totalJogos ? 'Coleção atualizada' : 'Aguardando sua primeira compra' ?></strong></div>
    </section>

    <section class="biblioteca-pedidos" id="compras" aria-labelledby="titulo-pedidos">
        <div class="biblioteca-pedidos-topo">
            <h2 id="titulo-pedidos">Meus pedidos</h2>
            <span>Status de pagamento e acompanhamento de pedidos</span>
        </div>
        <?php if (!$pedidos): ?>
            <p class="biblioteca-pedidos-vazio">Seus pedidos aparecerão aqui.</p>
        <?php else: ?>
            <div class="biblioteca-pedidos-lista">
                <?php foreach ($pedidos as $pedido): ?>
                    <?php
                    $statusPedido = (string) $pedido['status_pagamento'];
                    $possuiMidiaFisica = (int) $pedido['possui_fisico'] === 1;
                    $statusPedidoLabel = $statusPedido === 'pago'
                        ? ($possuiMidiaFisica ? 'Em preparação para envio' : 'Pago')
                        : ($statusPedido === 'recusado' ? 'Pagamento recusado' : 'Aguardando aprovação manual');
                    ?>
                    <article class="biblioteca-pedido" id="pedido-<?= (int) $pedido['id_pedido'] ?>">
                        <div class="biblioteca-pedido-info">
                            <strong>Pedido #<?= (int) $pedido['id_pedido'] ?></strong>
                            <span><?= $e($pedido['jogos'] ?: 'Itens indisponíveis') ?></span>
                            <time datetime="<?= $e(date('c', strtotime((string) $pedido['data_pedido']))) ?>">
                                <?= $e(date('d/m/Y H:i', strtotime((string) $pedido['data_pedido']))) ?>
                            </time>
                        </div>
                        <div class="biblioteca-pedido-status">
                            <span class="status-<?= $e($statusPedido) ?>"><?= $e($statusPedidoLabel) ?></span>
                            <strong><?= $e($moeda($pedido['valor_total'])) ?></strong>
                        </div>
                        <?php if ($statusPedido === 'recusado' && $pedido['motivo_recusa']): ?>
                            <p class="biblioteca-pedido-motivo">Motivo: <?= $e($pedido['motivo_recusa']) ?></p>
                        <?php endif; ?>
                        <?php if ($possuiMidiaFisica): ?>
                            <a class="biblioteca-pedido-link" href="./pagamento.php?pedido=<?= (int) $pedido['id_pedido'] ?>">
                                Acompanhar pedido
                            </a>
                        <?php elseif ($statusPedido !== 'pago'): ?>
                            <a class="biblioteca-pedido-link" href="./pagamento.php?pedido=<?= (int) $pedido['id_pedido'] ?>">
                                Ver pagamento
                            </a>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <div class="biblioteca-toolbar">
        <h2>Seus jogos</h2>
        <label for="ordem-biblioteca">Ordenar por</label>
        <select id="ordem-biblioteca" onchange="location.href='?ordem='+encodeURIComponent(this.value)">
            <option value="recent" <?= $ordenacao === 'recent' ? 'selected' : '' ?>>Mais recentes</option>
            <option value="name" <?= $ordenacao === 'name' ? 'selected' : '' ?>>Nome</option>
            <option value="value" <?= $ordenacao === 'value' ? 'selected' : '' ?>>Valor</option>
        </select>
    </div>

    <?php if (!$meus): ?>
        <section class="biblioteca-vazia">
            <div class="biblioteca-vazia-icone" aria-hidden="true">⌁</div>
            <h2>Sua biblioteca está vazia</h2>
            <p>Depois que o administrador aprovar uma compra, o jogo aparecerá aqui.</p>
            <a href="./catalogo.php">Explorar jogos</a>
        </section>
    <?php else: ?>
        <section class="biblioteca-grid" aria-label="Jogos adquiridos">
            <?php foreach ($meus as $jogo): ?>
                <?php
                $imagem = trim((string) $jogo['imagem']);
                $nome = (string) $jogo['nome'];
                $ehDigital = $jogo['tipo'] === 'digital';
                $tipoLabel = $jogo['tipo'] === 'digital'
                    ? 'Online'
                    : ($jogo['tipo'] === 'fisico' ? 'Física' : 'Não registrado');
                ?>
                <article class="biblioteca-card">
                    <a class="biblioteca-card-imagem" href="./compra.php?id=<?= $e($jogo['slug']) ?>">
                        <?php if ($imagem !== ''): ?>
                            <img src="<?= $e($imagem) ?>" alt="<?= $e($nome) ?>" loading="lazy">
                        <?php else: ?>
                            <span><?= $e($nome) ?></span>
                        <?php endif; ?>
                        <span class="biblioteca-status">Aprovado</span>
                    </a>
                    <div class="biblioteca-card-corpo">
                        <div class="biblioteca-card-topo">
                            <div>
                                <h3><?= $e($nome) ?></h3>
                                <p><?= $e($jogo['genero'] ?: 'Jogo') ?></p>
                            </div>
                            <strong><?= $jogo['preco'] === null ? 'Valor não registrado' : $e($moeda($jogo['preco'] * $jogo['quantidade'])) ?></strong>
                        </div>
                        <dl class="biblioteca-detalhes">
                            <div><dt>Aquisição</dt><dd><?= $e(date('d/m/Y', strtotime((string) $jogo['data']))) ?></dd></div>
                            <div><dt>Versão</dt><dd><?= $e($tipoLabel) ?><?= $jogo['condicao'] ? ' · ' . $e($jogo['condicao']) : '' ?></dd></div>
                            <?php if ($jogo['plataforma']): ?>
                                <div><dt>Plataforma</dt><dd><?= $e($jogo['plataforma']) ?></dd></div>
                            <?php endif; ?>
                        </dl>
                        <?php if ($ehDigital): ?>
                            <div class="biblioteca-keys">
                                <h4>Key do jogo</h4>
                                <?php if (!$jogo['chaves']): ?>
                                    <p class="biblioteca-chave-pendente">A compra foi aprovada, mas a key ainda não está vinculada. Entre em contato com o suporte.</p>
                                <?php else: ?>
                                    <?php foreach ($jogo['chaves'] as $chaveId): ?>
                                        <div class="biblioteca-chave-linha" data-chave-row>
                                            <span class="biblioteca-chave-valor" data-chave-output aria-live="polite">••••-••••-••••-••••</span>
                                            <button type="button" class="biblioteca-chave-acao" data-revelar-chave data-id="<?= $chaveId ?>">Revelar</button>
                                            <button type="button" class="biblioteca-chave-acao copiar" data-copiar-chave disabled>Copiar</button>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        <?php elseif ($jogo['tipo'] === 'fisico'): ?>
                            <p class="biblioteca-chave-pendente">Produto físico. Não há key digital para exibir.</p>
                        <?php else: ?>
                            <p class="biblioteca-chave-pendente">O formato desta compra antiga não foi registrado no banco.</p>
                        <?php endif; ?>
                        <?php if ($jogo['tipo'] === 'fisico'): ?>
                            <a class="biblioteca-ver-pedido" href="./pagamento.php?pedido=<?= (int) $jogo['pedido_id'] ?>">Acompanhar pedido #<?= (int) $jogo['pedido_id'] ?></a>
                        <?php else: ?>
                            <a class="biblioteca-ver-pedido" href="#pedido-<?= (int) $jogo['pedido_id'] ?>">Pedido #<?= (int) $jogo['pedido_id'] ?></a>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
</main>
<?php require './view/footer.php'; ?>
<script>
document.addEventListener('click', async (event) => {
    const revealButton = event.target.closest('[data-revelar-chave]');
    if (revealButton) {
        const row = revealButton.closest('[data-chave-row]');
        const output = row.querySelector('[data-chave-output]');
        revealButton.disabled = true;
        try {
            const response = await fetch('./data/chave_api.php?id=' + encodeURIComponent(revealButton.dataset.id), {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' }
            });
            const result = await response.json();
            if (!response.ok || !result.success || typeof result.key !== 'string') {
                throw new Error(result.error || result.erro || 'Não foi possível carregar a key.');
            }
            output.textContent = result.key;
            row.querySelector('[data-copiar-chave]').disabled = false;
            revealButton.textContent = 'Key revelada';
        } catch (error) {
            revealButton.disabled = false;
            window.alert(error.message || 'Falha ao carregar a key.');
        }
        return;
    }

    const copyButton = event.target.closest('[data-copiar-chave]');
    if (!copyButton) {
        return;
    }
    const key = copyButton.closest('[data-chave-row]').querySelector('[data-chave-output]').textContent;
    try {
        await navigator.clipboard.writeText(key);
        copyButton.textContent = 'Copiada';
    } catch (error) {
        const input = document.createElement('textarea');
        input.value = key;
        input.setAttribute('readonly', '');
        input.style.position = 'fixed';
        input.style.opacity = '0';
        document.body.appendChild(input);
        input.select();
        const copied = document.execCommand('copy');
        input.remove();
        if (!copied) {
            window.alert('Não foi possível copiar a key. Selecione e copie manualmente.');
            return;
        }
        copyButton.textContent = 'Copiada';
    }
});
</script>
</body>
</html>
