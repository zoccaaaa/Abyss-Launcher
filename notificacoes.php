<?php
require __DIR__ . '/data/auth.php';
require_once __DIR__ . '/data/pdo.php';

$pdo = abyssPdo();
$usuarioId = (int) $_SESSION['usuario_id'];
$usuarioAdmin = ($_SESSION['usuario_tipo'] ?? '') === 'admin';
if (empty($_SESSION['csrf_notificacoes'])) {
    $_SESSION['csrf_notificacoes'] = bin2hex(random_bytes(32));
}

$mensagem = $_SESSION['feedback_notificacoes'] ?? '';
unset($_SESSION['feedback_notificacoes']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    if (!hash_equals($_SESSION['csrf_notificacoes'], $csrf)) {
        $_SESSION['feedback_notificacoes'] = 'Sua sessão expirou. Atualize a página e tente novamente.';
    } else {
        $acao = is_string($_POST['acao'] ?? null) ? $_POST['acao'] : '';
        if ($acao === 'marcar_todas') {
            $atualizar = $pdo->prepare(
                'UPDATE notificacoes SET lida_em=NOW() WHERE id_usuario=:usuario AND lida_em IS NULL'
            );
            $atualizar->execute(['usuario' => $usuarioId]);
            $_SESSION['feedback_notificacoes'] = 'Todas as notificações foram marcadas como lidas.';
        } elseif ($acao === 'marcar_lida') {
            $idNotificacao = filter_var($_POST['id_notificacao'] ?? null, FILTER_VALIDATE_INT);
            if ($idNotificacao === false || $idNotificacao < 1) {
                $_SESSION['feedback_notificacoes'] = 'Notificação inválida.';
            } else {
                $atualizar = $pdo->prepare(
                    'UPDATE notificacoes SET lida_em=NOW()
                     WHERE id_notificacao=:id AND id_usuario=:usuario AND lida_em IS NULL'
                );
                $atualizar->execute(['id' => $idNotificacao, 'usuario' => $usuarioId]);
                $_SESSION['feedback_notificacoes'] = 'Notificação atualizada.';
            }
        } else {
            $_SESSION['feedback_notificacoes'] = 'Ação de notificação inválida.';
        }
    }

    header('Location: ./notificacoes.php');
    exit;
}

$consulta = $pdo->prepare(
    'SELECT id_notificacao, tipo, titulo, descricao, id_pedido, criada_em, lida_em
     FROM notificacoes WHERE id_usuario=:usuario
     ORDER BY criada_em DESC, id_notificacao DESC'
);
$consulta->execute(['usuario' => $usuarioId]);
$notificacoes = $consulta->fetchAll();
$naoLidas = array_values(array_filter($notificacoes, static fn (array $item): bool => $item['lida_em'] === null));
$lidas = array_values(array_filter($notificacoes, static fn (array $item): bool => $item['lida_em'] !== null));

$destinoNotificacao = static function (array $item) use ($usuarioAdmin): string {
    $pedidoId = (int) ($item['id_pedido'] ?? 0);
    if ($pedidoId > 0 && $usuarioAdmin && $item['tipo'] === 'pagamento_pendente') {
        return './painel.php?secao=vendas&pedido_id=' . $pedidoId . '#pedido-' . $pedidoId;
    }
    if ($pedidoId > 0 && in_array($item['tipo'], ['pedido_pendente', 'pedido_fisico_recebido', 'pagamento_recusado'], true)) {
        return './pagamento.php?pedido=' . $pedidoId;
    }
    if ($item['tipo'] === 'key_liberada' || $item['tipo'] === 'pagamento_aprovado') {
        return './biblioteca.php';
    }
    if ($pedidoId > 0) {
        return './biblioteca.php#pedido-' . $pedidoId;
    }
    return './catalogo.php';
};

$e = static fn ($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
$dataNotificacao = static fn ($data): string => $data
    ? date('d/m/Y H:i', strtotime((string) $data))
    : '';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notificações | Abyss</title>
    <link rel="icon" type="image/png" href="./imagens/logo.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="./css/header.css">
    <link rel="stylesheet" href="./css/footer.css">
    <link rel="stylesheet" href="./css/notificacoes.css">
</head>
<body>
    <?php require './view/header.php'; ?>

    <main class="pagina-notificacoes">
        <header class="topo-notificacoes">
            <div>
                <p class="rotulo-notificacoes">CENTRAL DA ABYSS</p>
                <h1>Notificações</h1>
                <p>Atualizações importantes sobre sua conta e seus pedidos.</p>
            </div>
            <?php if ($naoLidas): ?>
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= $e($_SESSION['csrf_notificacoes']) ?>">
                    <input type="hidden" name="acao" value="marcar_todas">
                    <button class="botao-lidas" type="submit">Marcar todas como lidas</button>
                </form>
            <?php endif; ?>
        </header>

        <?php if ($mensagem !== ''): ?>
            <p class="mensagem-notificacoes" role="status"><?= $e($mensagem) ?></p>
        <?php endif; ?>

        <section class="lista-notificacoes" aria-labelledby="titulo-nao-lidas">
            <h2 id="titulo-nao-lidas">Não lidas <span><?= count($naoLidas) ?></span></h2>
            <?php if (!$naoLidas): ?>
                <p class="notificacoes-vazio">Você está em dia. Não há notificações novas.</p>
            <?php else: ?>
                <?php foreach ($naoLidas as $item): ?>
                    <article class="notificacao-card nao-lida">
                        <span class="ponto-notificacao" aria-hidden="true"></span>
                        <div class="conteudo-notificacao">
                            <a class="titulo-notificacao" href="<?= $e($destinoNotificacao($item)) ?>"><?= $e($item['titulo']) ?></a>
                            <p><?= $e($item['descricao']) ?></p>
                            <time datetime="<?= $e(date('c', strtotime((string) $item['criada_em']))) ?>"><?= $e($dataNotificacao($item['criada_em'])) ?></time>
                        </div>
                        <form method="post">
                            <input type="hidden" name="csrf_token" value="<?= $e($_SESSION['csrf_notificacoes']) ?>">
                            <input type="hidden" name="acao" value="marcar_lida">
                            <input type="hidden" name="id_notificacao" value="<?= (int) $item['id_notificacao'] ?>">
                            <button class="botao-lida" type="submit">Marcar como lida</button>
                        </form>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>

        <section class="lista-notificacoes" aria-labelledby="titulo-lidas">
            <h2 id="titulo-lidas">Lidas <span><?= count($lidas) ?></span></h2>
            <?php if (!$lidas): ?>
                <p class="notificacoes-vazio">As notificações que você marcar como lidas aparecerão aqui.</p>
            <?php else: ?>
                <?php foreach ($lidas as $item): ?>
                    <article class="notificacao-card lida">
                        <div class="conteudo-notificacao">
                            <a class="titulo-notificacao" href="<?= $e($destinoNotificacao($item)) ?>"><?= $e($item['titulo']) ?></a>
                            <p><?= $e($item['descricao']) ?></p>
                            <time datetime="<?= $e(date('c', strtotime((string) $item['criada_em']))) ?>"><?= $e($dataNotificacao($item['criada_em'])) ?></time>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
    </main>

    <?php require './view/footer.php'; ?>
</body>
</html>
