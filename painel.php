<?php
require './data/auth.php';
require_once __DIR__ . '/data/inventario.php';
require_once __DIR__ . '/data/pdo.php';
require_once __DIR__ . '/data/cupons.php';
require_once __DIR__ . '/data/pagamentos.php';
inventarioSemear($conn);

if (empty($_SESSION['csrf_painel'])) {
    $_SESSION['csrf_painel'] = bin2hex(random_bytes(32));
}

function painelTamanhoTexto(string $texto): int
{
    return function_exists('mb_strlen') ? mb_strlen($texto, 'UTF-8') : strlen($texto);
}

$feedbackPagamentos = $_SESSION['feedback_pagamentos'] ?? '';
unset($_SESSION['feedback_pagamentos']);

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && in_array($_POST['acao'] ?? '', ['revisar_pagamento', 'cadastrar_keys', 'criar_cupom', 'alternar_cupom'], true)
) {
    $csrfRecebido = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    if (!hash_equals($_SESSION['csrf_painel'], $csrfRecebido)) {
        $_SESSION['feedback_pagamentos'] = 'Sua sessão expirou. Atualize a página e tente novamente.';
    } else {
        try {
            $pdoPagamentos = abyssPdo();
            cuponsPreparar($pdoPagamentos);
            if (($_POST['acao'] ?? '') === 'revisar_pagamento') {
                $pedidoId = filter_var($_POST['id_pedido'] ?? null, FILTER_VALIDATE_INT);
                $decisao = is_string($_POST['decisao'] ?? null) ? $_POST['decisao'] : '';
                $motivo = is_string($_POST['motivo'] ?? null) ? trim($_POST['motivo']) : '';
                if ($pedidoId === false || $pedidoId < 1) {
                    throw new InvalidArgumentException('Pedido inválido.');
                }
                pagamentosDecidirPedido(
                    $pdoPagamentos,
                    $pedidoId,
                    (int) $_SESSION['usuario_id'],
                    $decisao,
                    $motivo
                );
                $_SESSION['feedback_pagamentos'] = $decisao === 'aprovar'
                    ? 'Pagamento aprovado; as keys digitais foram liberadas na biblioteca do cliente.'
                    : 'Pagamento recusado. O cliente foi notificado e o estoque reservado foi restaurado.';
            } elseif (($_POST['acao'] ?? '') === 'cadastrar_keys') {
                $slugJogo = is_string($_POST['slug_jogo'] ?? null) ? trim($_POST['slug_jogo']) : '';
                $linhasKeys = is_string($_POST['keys'] ?? null) ? $_POST['keys'] : '';
                $quantidadeKeys = pagamentosAdicionarChaves(
                    $pdoPagamentos,
                    (int) $_SESSION['usuario_id'],
                    $slugJogo,
                    $linhasKeys
                );
                $_SESSION['feedback_pagamentos'] = $quantidadeKeys . ' key(s) cadastrada(s) para o estoque digital.';
            } elseif (($_POST['acao'] ?? '') === 'criar_cupom') {
                $codigoCupom = is_string($_POST['codigo_cupom'] ?? null)
                    ? strtolower(trim($_POST['codigo_cupom']))
                    : '';
                $percentualBruto = is_string($_POST['desconto_percentual'] ?? null)
                    ? trim($_POST['desconto_percentual'])
                    : '';
                $percentualCupom = filter_var($percentualBruto, FILTER_VALIDATE_FLOAT);
                if (!preg_match('/^[a-z0-9][a-z0-9_-]{2,31}$/', $codigoCupom)) {
                    throw new InvalidArgumentException('Use 3 a 32 caracteres: letras, números, hífen ou sublinhado.');
                }
                if (
                    $percentualCupom === false
                    || !is_finite((float) $percentualCupom)
                    || $percentualCupom < 0.01
                    || $percentualCupom > 100
                ) {
                    throw new InvalidArgumentException('Informe um desconto entre 0,01% e 100%.');
                }

                try {
                    $criarCupom = $pdoPagamentos->prepare(
                        'INSERT INTO cupons (codigo, desconto_percentual, criado_por)
                         VALUES (:codigo, :percentual, :admin)'
                    );
                    $criarCupom->execute([
                        'codigo' => $codigoCupom,
                        'percentual' => number_format((float) $percentualCupom, 2, '.', ''),
                        'admin' => (int) $_SESSION['usuario_id'],
                    ]);
                } catch (PDOException $erro) {
                    if (($erro->errorInfo[0] ?? null) === '23000') {
                        throw new InvalidArgumentException('Já existe um cupom com esse código.');
                    }
                    throw $erro;
                }
                $_SESSION['feedback_pagamentos'] = 'Cupom ' . $codigoCupom . ' criado.';
            } else {
                $idCupom = filter_var($_POST['id_cupom'] ?? null, FILTER_VALIDATE_INT);
                if ($idCupom === false || $idCupom < 1) {
                    throw new InvalidArgumentException('Cupom inválido.');
                }
                $buscarCupom = $pdoPagamentos->prepare(
                    'SELECT codigo, ativo FROM cupons WHERE id_cupom=:id LIMIT 1'
                );
                $buscarCupom->execute(['id' => $idCupom]);
                $cupomAtual = $buscarCupom->fetch();
                if (!$cupomAtual) {
                    throw new InvalidArgumentException('O cupom informado não foi encontrado.');
                }
                $novoEstadoCupom = (int) $cupomAtual['ativo'] === 1 ? 0 : 1;
                $atualizarCupom = $pdoPagamentos->prepare(
                    'UPDATE cupons SET ativo=:ativo WHERE id_cupom=:id'
                );
                $atualizarCupom->execute(['ativo' => $novoEstadoCupom, 'id' => $idCupom]);
                $_SESSION['feedback_pagamentos'] = 'Cupom ' . $cupomAtual['codigo']
                    . ($novoEstadoCupom === 1 ? ' ativado.' : ' desativado.');
            }
        } catch (InvalidArgumentException | RuntimeException $erro) {
            $_SESSION['feedback_pagamentos'] = $erro->getMessage();
        } catch (Throwable $erro) {
            error_log('Falha ao gerenciar pagamentos no painel: ' . $erro->getMessage());
            $_SESSION['feedback_pagamentos'] = 'Não foi possível concluir a operação. Tente novamente.';
        }
    }

    $destinoPainel = isset($_POST['id_pedido'])
        ? '#pedido-' . (int) $_POST['id_pedido']
        : (in_array($_POST['acao'] ?? '', ['criar_cupom', 'alternar_cupom'], true) ? '#cupons' : '#keys');
    header('Location: ./painel.php?secao=vendas' . $destinoPainel);
    exit;
}

$feedbackProdutos = $_SESSION['feedback_produtos'] ?? '';
unset($_SESSION['feedback_produtos']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['acao'] ?? '', ['criar_jogo', 'atualizar_estoque', 'atualizar_preco', 'alternar_ativo', 'alternar_destaque'], true)) {
    $csrfRecebido = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    if (!hash_equals($_SESSION['csrf_painel'], $csrfRecebido)) {
        $_SESSION['feedback_produtos'] = 'Sua sessão expirou. Atualize a página e tente novamente.';
    } else {
        $acaoProduto = (string) $_POST['acao'];

        try {
        if ($acaoProduto === 'criar_jogo') {
            $nome = is_string($_POST['nome'] ?? null) ? trim($_POST['nome']) : '';
            $marca = is_string($_POST['marca'] ?? null) ? trim($_POST['marca']) : '';
            $genero = is_string($_POST['categoria'] ?? null) ? trim($_POST['categoria']) : '';
            $imagem = is_string($_POST['imagem'] ?? null) ? trim($_POST['imagem']) : '';
            $descricao = is_string($_POST['descricao'] ?? null) ? trim($_POST['descricao']) : '';
            $plataformas = is_string($_POST['plataformas'] ?? null) ? trim($_POST['plataformas']) : '';
            $precoBruto = is_string($_POST['preco'] ?? null) ? trim($_POST['preco']) : '';
            $preco = filter_var($precoBruto, FILTER_VALIDATE_FLOAT);
            $tipoMidia = is_string($_POST['tipo_midia'] ?? null) ? $_POST['tipo_midia'] : '';
            $estoqueInicial = filter_var($_POST['estoque_inicial'] ?? null, FILTER_VALIDATE_INT);
            $destaque = ($_POST['destaque'] ?? null) === '1' ? 1 : 0;
            $imagemValida = $imagem === ''
                || filter_var($imagem, FILTER_VALIDATE_URL) !== false
                || (preg_match('~^(?:\\./)?(?:img|imagens|uploads)/[A-Za-z0-9._%/ -]+$~', $imagem) === 1 && strpos($imagem, '..') === false);

            if (
                $nome === '' || $marca === '' || $genero === ''
                || $preco === false || !is_finite((float) $preco) || $preco <= 0 || $preco > 99999999.99
                || !in_array($tipoMidia, ['digital', 'fisico'], true)
                || $estoqueInicial === false || $estoqueInicial < 0 || $estoqueInicial > 100000
            ) {
                $_SESSION['feedback_produtos'] = 'Informe os dados do produto, selecione a mídia e use preço e estoque válidos.';
            } elseif (painelTamanhoTexto($nome) > 100 || painelTamanhoTexto($marca) > 100 || painelTamanhoTexto($genero) > 255 || painelTamanhoTexto($descricao) > 5000 || painelTamanhoTexto($plataformas) > 255 || strlen($imagem) > 255 || !$imagemValida) {
                $_SESSION['feedback_produtos'] = 'Um dos campos excede o limite ou a imagem informada não é válida.';
            } else {
                $slug = inventarioGerarSlug($nome);
                $slugBase = $slug;
                $sufixo = 2;
                $verificarSlug = $conn->prepare('SELECT id_jogo FROM jogos WHERE slug=? LIMIT 1');
                while ($slug !== '') {
                    $verificarSlug->bind_param('s', $slug);
                    $verificarSlug->execute();
                    if (!$verificarSlug->get_result()->fetch_assoc()) {
                        break;
                    }
                    $slug = $slugBase . '-' . $sufixo++;
                }

                $categoriaQuery = $conn->prepare('SELECT id_categoria FROM categorias WHERE nome=? LIMIT 1');
                $nomeCategoriaJogo = 'Jogos';
                $categoriaQuery->bind_param('s', $nomeCategoriaJogo);
                $categoriaQuery->execute();
                $categoriaLinha = $categoriaQuery->get_result()->fetch_assoc();

                if ($slug === '') {
                    $_SESSION['feedback_produtos'] = 'Não foi possível preparar o cadastro do jogo.';
                } else {
                    if (!$categoriaLinha) {
                        $inserirCategoria = $conn->prepare('INSERT INTO categorias (nome) VALUES (?)');
                        $inserirCategoria->bind_param('s', $nomeCategoriaJogo);
                        $inserirCategoria->execute();
                        $idCategoriaJogo = (int) $conn->insert_id;
                    } else {
                        $idCategoriaJogo = (int) $categoriaLinha['id_categoria'];
                    }
                    $estoqueOnline = $tipoMidia === 'digital' ? $estoqueInicial : 0;
                    $estoqueFisico = $tipoMidia === 'fisico' ? $estoqueInicial : 0;
                    $precoOnline = $tipoMidia === 'digital' ? (float) $preco : 0.0;
                    $precoFisico = $tipoMidia === 'fisico' ? (float) $preco : 0.0;
                    $precoBase = (float) $preco;
                    $inserirJogo = $conn->prepare(
                        'INSERT INTO jogos
                        (id_categoria, nome, estoque, preco, imagem, slug, marca, genero, descricao, plataformas,
                         ativo, destaque, estoque_online, estoque_fisico, preco_online, preco_fisico, customizado)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, NULLIF(?, 0), NULLIF(?, 0), 1)'
                    );
                    $inserirJogo->bind_param(
                        'isidssssssiiidd',
                        $idCategoriaJogo,
                        $nome,
                        $estoqueInicial,
                        $precoBase,
                        $imagem,
                        $slug,
                        $marca,
                        $genero,
                        $descricao,
                        $plataformas,
                        $destaque,
                        $estoqueOnline,
                        $estoqueFisico,
                        $precoOnline,
                        $precoFisico
                    );
                    $inserirJogo->execute();
                    $_SESSION['feedback_produtos'] = 'Produto de mídia '
                        . ($tipoMidia === 'digital' ? 'digital' : 'física')
                        . ' cadastrado com estoque inicial de ' . $estoqueInicial . ' unidade(s).';
                }
            }
        } else {
            $slug = is_string($_POST['slug'] ?? null) ? trim($_POST['slug']) : '';
            $jogoAtual = $slug !== '' ? inventarioBuscar($conn, $slug) : null;
            if (!$jogoAtual) {
                $_SESSION['feedback_produtos'] = 'O jogo informado não foi encontrado.';
            } elseif ($acaoProduto === 'atualizar_estoque') {
                $online = filter_var($_POST['estoque_online'] ?? null, FILTER_VALIDATE_INT);
                $fisico = filter_var($_POST['estoque_fisico'] ?? null, FILTER_VALIDATE_INT);
                if ($online === false || $fisico === false || $online < 0 || $fisico < 0 || $online > 100000 || $fisico > 100000) {
                    $_SESSION['feedback_produtos'] = 'Informe estoques entre 0 e 100.000 unidades.';
                } else {
                    $total = $online + $fisico;
                    $atualizarEstoque = $conn->prepare('UPDATE jogos SET estoque_online=?, estoque_fisico=?, estoque=? WHERE slug=?');
                    $atualizarEstoque->bind_param('iiis', $online, $fisico, $total, $slug);
                    $atualizarEstoque->execute();
                    $_SESSION['feedback_produtos'] = 'Estoque atualizado.';
                }
            } elseif ($acaoProduto === 'atualizar_preco') {
                $precoOnlineBruto = is_string($_POST['preco_online'] ?? null) ? trim($_POST['preco_online']) : '';
                $precoFisicoBruto = is_string($_POST['preco_fisico'] ?? null) ? trim($_POST['preco_fisico']) : '';
                $precoOnline = $precoOnlineBruto === '' ? null : filter_var($precoOnlineBruto, FILTER_VALIDATE_FLOAT);
                $precoFisico = $precoFisicoBruto === '' ? null : filter_var($precoFisicoBruto, FILTER_VALIDATE_FLOAT);
                $precoMaximo = 99999999.99;
                $precosInvalidos = false;
                foreach ([$precoOnline, $precoFisico] as $precoCanal) {
                    if ($precoCanal !== null && (
                        !is_numeric($precoCanal)
                        || !is_finite((float) $precoCanal)
                        || $precoCanal < 0.01
                        || $precoCanal > $precoMaximo
                    )) {
                        $precosInvalidos = true;
                    }
                }
                $precosConfigurados = array_values(array_filter(
                    [$precoOnline, $precoFisico],
                    static fn ($precoCanal): bool => $precoCanal !== null && is_numeric($precoCanal)
                ));
                $exigeAmbosPrecos = (int) $jogoAtual['customizado'] !== 1;
                if (
                    $precosInvalidos || !$precosConfigurados
                    || ($exigeAmbosPrecos && count($precosConfigurados) !== 2)
                ) {
                    $_SESSION['feedback_produtos'] = $exigeAmbosPrecos
                        ? 'Informe preços válidos para os dois formatos deste produto.'
                        : 'Informe ao menos um preço entre R$ 0,01 e R$ 99.999.999,99.';
                } else {
                    $precoOnlinePersistido = $precoOnline === null ? 0.0 : (float) $precoOnline;
                    $precoFisicoPersistido = $precoFisico === null ? 0.0 : (float) $precoFisico;
                    $precoBase = min(array_map('floatval', $precosConfigurados));
                    $atualizarPreco = $conn->prepare(
                        'UPDATE jogos SET preco_online=NULLIF(?, 0), preco_fisico=NULLIF(?, 0), preco=? WHERE slug=?'
                    );
                    $atualizarPreco->bind_param('ddds', $precoOnlinePersistido, $precoFisicoPersistido, $precoBase, $slug);
                    $atualizarPreco->execute();
                    $_SESSION['feedback_produtos'] = 'Preços atualizados.';
                }
            } else {
                $campoAlternado = $acaoProduto === 'alternar_ativo' ? 'ativo' : 'destaque';
                $valorAlternado = (int) $jogoAtual[$campoAlternado] === 1 ? 0 : 1;
                $atualizarFlag = $conn->prepare("UPDATE jogos SET `$campoAlternado`=? WHERE slug=?");
                $atualizarFlag->bind_param('is', $valorAlternado, $slug);
                $atualizarFlag->execute();
                $_SESSION['feedback_produtos'] = $campoAlternado === 'ativo'
                    ? ($valorAlternado ? 'Jogo ativado.' : 'Jogo desativado.')
                    : ($valorAlternado ? 'Jogo marcado como destaque.' : 'Destaque removido.');
            }
        }
        } catch (Throwable $erro) {
            error_log('Falha ao salvar produto ou estoque no painel: ' . $erro->getMessage());
            $_SESSION['feedback_produtos'] = 'Não foi possível salvar as alterações do produto. Tente novamente.';
        }
    }

    header('Location: ./painel.php?secao=produtos');
    exit;
}

$jogosPainel = inventarioLinhas($conn);

$feedbackUsuarios = $_SESSION['feedback_usuarios'] ?? '';
unset($_SESSION['feedback_usuarios']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'editar_usuario') {
    $csrfRecebido = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    if (!hash_equals($_SESSION['csrf_painel'], $csrfRecebido)) {
        $_SESSION['feedback_usuarios'] = 'Sua sessão expirou. Atualize a página e tente novamente.';
    } else {
        $idUsuario = filter_input(INPUT_POST, 'id_usuario', FILTER_VALIDATE_INT);
        $nomeUsuario = is_string($_POST['nome'] ?? null) ? trim($_POST['nome']) : '';
        $emailUsuario = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
        $tipoUsuario = is_string($_POST['tipo'] ?? null) ? $_POST['tipo'] : '';
        $ativoUsuario = ($_POST['ativo'] ?? null) === '1' ? 1 : 0;
        $justificativa = is_string($_POST['justificativa'] ?? null) ? trim($_POST['justificativa']) : '';

        if (!$idUsuario || $nomeUsuario === '' || !filter_var($emailUsuario, FILTER_VALIDATE_EMAIL)) {
            $_SESSION['feedback_usuarios'] = 'Informe um nome e um e-mail válidos.';
        } elseif (!in_array($tipoUsuario, ['admin', 'usuario'], true)) {
            $_SESSION['feedback_usuarios'] = 'O nível de acesso selecionado é inválido.';
        } elseif (painelTamanhoTexto($nomeUsuario) > 30 || painelTamanhoTexto($emailUsuario) > 150 || painelTamanhoTexto($justificativa) > 1000) {
            $_SESSION['feedback_usuarios'] = 'O nome ou e-mail excede o limite permitido.';
        } elseif (!$ativoUsuario && $justificativa === '') {
            $_SESSION['feedback_usuarios'] = 'Informe uma justificativa para desativar a conta.';
        } else {
            $consultaUsuario = $conn->prepare('SELECT tipo, ativo FROM usuarios WHERE id_usuario=?');
            $consultaUsuario->bind_param('i', $idUsuario);
            $consultaUsuario->execute();
            $usuarioAtual = $consultaUsuario->get_result()->fetch_assoc();
            $editarPropriaConta = $idUsuario === (int) $_SESSION['usuario_id'];

            if (!$usuarioAtual) {
                $_SESSION['feedback_usuarios'] = 'Essa conta não foi encontrada.';
            } elseif ($editarPropriaConta && ($tipoUsuario !== 'admin' || !$ativoUsuario)) {
                $_SESSION['feedback_usuarios'] = 'Não é possível remover seu próprio acesso administrativo.';
            } else {
                $removendoAdminAtivo = $usuarioAtual['tipo'] === 'admin'
                    && (int) $usuarioAtual['ativo'] === 1
                    && ($tipoUsuario !== 'admin' || !$ativoUsuario);
                $ultimoAdminAtivo = false;

                if ($removendoAdminAtivo) {
                    $contagemAdmins = $conn->query("SELECT COUNT(*) AS total FROM usuarios WHERE tipo='admin' AND ativo=1");
                    $ultimoAdminAtivo = (int) $contagemAdmins->fetch_assoc()['total'] <= 1;
                }

                if ($ultimoAdminAtivo) {
                    $_SESSION['feedback_usuarios'] = 'O último administrador ativo não pode ser removido.';
                } else {
                    try {
                        $justificativaSalva = $ativoUsuario ? null : $justificativa;
                        $atualizacao = $conn->prepare('UPDATE usuarios SET nome=?, email=?, tipo=?, ativo=?, justificativa_desativacao=? WHERE id_usuario=?');
                        $atualizacao->bind_param('sssisi', $nomeUsuario, $emailUsuario, $tipoUsuario, $ativoUsuario, $justificativaSalva, $idUsuario);
                        $atualizacao->execute();
                        $_SESSION['feedback_usuarios'] = 'Conta atualizada com sucesso.';
                    } catch (mysqli_sql_exception $erro) {
                        $_SESSION['feedback_usuarios'] = $erro->getCode() === 1062
                            ? 'Esse e-mail já está sendo usado por outra conta.'
                            : 'Não foi possível atualizar a conta.';
                        error_log('Falha ao editar conta no painel: ' . $erro->getMessage());
                    }
                }
            }
        }
    }

    header('Location: ./painel.php?secao=usuarios');
    exit;
}

$usuariosPainel = [];
$resultadoUsuarios = $conn->query('SELECT id_usuario, nome, email, tipo, ativo, justificativa_desativacao FROM usuarios ORDER BY id_usuario');
$usuariosPainel = $resultadoUsuarios->fetch_all(MYSQLI_ASSOC);

$consultaAtivos = $conn->query('SELECT COUNT(*) AS total FROM usuarios WHERE ativo=1');
$totalUsuariosAtivos = (int) $consultaAtivos->fetch_assoc()['total'];

$pdoPagamentos = abyssPdo();
cuponsPreparar($pdoPagamentos);
$cuponsPainel = cuponsListar($pdoPagamentos);
$consultaPedidosPainel = $pdoPagamentos->query(
    "SELECT p.id_pedido, p.id_usuario, p.data_pedido, p.valor_total,
            p.status_pagamento, p.validado_em, p.motivo_recusa, u.nome AS cliente, u.email,
            (SELECT GROUP_CONCAT(CONCAT(j.nome, ' ×', i.quantidade) ORDER BY i.id_itens_pedido SEPARATOR ', ')
             FROM itens_pedido i
             INNER JOIN jogos j ON j.id_jogo=i.id_jogo
             WHERE i.id_pedido=p.id_pedido) AS jogos,
            EXISTS(SELECT 1 FROM itens_pedido fisico
                   WHERE fisico.id_pedido=p.id_pedido AND fisico.tipo='fisico') AS possui_fisico
     FROM pedidos p
     INNER JOIN usuarios u ON u.id_usuario=p.id_usuario
     ORDER BY (p.status_pagamento='aguardando_pagamento') DESC, p.data_pedido DESC, p.id_pedido DESC"
);
$pedidosPainel = $consultaPedidosPainel->fetchAll();
$pedidosPendentes = array_values(array_filter(
    $pedidosPainel,
    static fn (array $pedido): bool => $pedido['status_pagamento'] === 'aguardando_pagamento'
));
$historicoPagamentos = array_values(array_filter(
    $pedidosPainel,
    static fn (array $pedido): bool => $pedido['status_pagamento'] !== 'aguardando_pagamento'
));
$pedidosAprovados = array_values(array_filter(
    $pedidosPainel,
    static fn (array $pedido): bool => $pedido['status_pagamento'] === 'pago'
));
$receitaAprovada = array_sum(array_map(
    static fn (array $pedido): float => (float) $pedido['valor_total'],
    $pedidosAprovados
));
$ticketMedio = $pedidosAprovados
    ? $receitaAprovada / count($pedidosAprovados)
    : 0.0;
$consultaKeysDisponiveis = $pdoPagamentos->query(
    "SELECT j.slug, COUNT(k.id_chave) AS disponiveis
     FROM jogos j
     LEFT JOIN chaves_jogo k ON k.id_jogo=j.id_jogo AND k.status='disponivel'
     GROUP BY j.id_jogo, j.slug"
);
$keysDisponiveis = [];
foreach ($consultaKeysDisponiveis->fetchAll() as $linhaKeys) {
    $keysDisponiveis[$linhaKeys['slug']] = (int) $linhaKeys['disponiveis'];
}

$produtosAtivos = 0;
$produtosAcabando = 0;
foreach ($jogosPainel as $linhaProduto) {
    if ((int) $linhaProduto['ativo'] !== 1) {
        continue;
    }

    $produtosAtivos++;
    $customizado = (int) $linhaProduto['customizado'] === 1;
    $estoqueOnlineBaixo = (!$customizado || $linhaProduto['preco_online'] !== null)
        && (int) $linhaProduto['estoque_online'] <= 5;
    $estoqueFisicoBaixo = (!$customizado || $linhaProduto['preco_fisico'] !== null)
        && (int) $linhaProduto['estoque_fisico'] <= 5;
    if ($estoqueOnlineBaixo || $estoqueFisicoBaixo) {
        $produtosAcabando++;
    }
}

$pedidosConcluidos = count($pedidosAprovados);
$pedidosRecentes = $pedidosPainel;
usort($pedidosRecentes, static function (array $a, array $b): int {
    $comparacaoData = strcmp((string) $b['data_pedido'], (string) $a['data_pedido']);
    return $comparacaoData !== 0
        ? $comparacaoData
        : ((int) $b['id_pedido'] <=> (int) $a['id_pedido']);
});
$pedidosRecentes = array_slice($pedidosRecentes, 0, 5);

$receitaDiaria = [];
$hoje = new DateTimeImmutable('today');
for ($diasAtras = 6; $diasAtras >= 0; $diasAtras--) {
    $dia = $hoje->modify('-' . $diasAtras . ' days')->format('Y-m-d');
    $receitaDiaria[$dia] = 0.0;
}
foreach ($pedidosAprovados as $pedidoAprovado) {
    $dataReceita = $pedidoAprovado['validado_em'] ?: $pedidoAprovado['data_pedido'];
    $timestampPedido = strtotime((string) $dataReceita);
    if ($timestampPedido === false) {
        continue;
    }
    $diaPedido = date('Y-m-d', $timestampPedido);
    if (isset($receitaDiaria[$diaPedido])) {
        $receitaDiaria[$diaPedido] += (float) $pedidoAprovado['valor_total'];
    }
}
$maiorReceitaDiaria = $receitaDiaria ? max($receitaDiaria) : 0.0;

$selecao = is_string($_GET['secao'] ?? null) ? $_GET['secao'] : 'painel';

$secoes = ['painel', 'produtos', 'usuarios', 'vendas'];

if (!in_array($selecao, $secoes, true)) {
    $selecao = 'painel';
}

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Abyss | Painel Administrativo</title>
    <link rel="icon" type="image/png" href="./imagens/logo.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="./css/header.css">
    <link rel="stylesheet" href="./css/painel.css">
</head>

<body>

    <?php require './view/header.php'; ?>

    <main class="painel">

        <nav class="comeco" aria-label="Navegação do painel">

            <button type="button" onclick="mudarSecao('painel')" class="txt <?= $selecao === 'painel' ? 'ativo' : '' ?>"
                <?= $selecao === 'painel' ? 'aria-current="page"' : '' ?>>
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M4 19V5m0 14h16M8 15V9m5 6V5m5 10v-4" />
                </svg>
                <h1>Visão geral</h1>
            </button>

            <button type="button" onclick="mudarSecao('produtos')"
                class="txt <?= $selecao === 'produtos' ? 'ativo' : '' ?>" <?= $selecao === 'produtos' ? 'aria-current="page"' : '' ?>>
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path d="m12 3 8 4.5v9L12 21l-8-4.5v-9L12 3Z" />
                    <path d="m4.5 7.8 7.5 4.3 7.5-4.3M12 12v9" />
                </svg>
                <h1>Produtos e estoque</h1>
            </button>

            <button type="button" onclick="mudarSecao('usuarios')"
                class="txt <?= $selecao === 'usuarios' ? 'ativo' : '' ?>" <?= $selecao === 'usuarios' ? 'aria-current="page"' : '' ?>>
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path
                        d="M16 21v-2a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v2m5-10a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm12 10v-2a4 4 0 0 0-3-3.87m-1-11.13a4 4 0 0 1" />
                </svg>
                <h1>Usuários</h1>
            </button>

            <button type="button" onclick="mudarSecao('vendas')" class="txt <?= $selecao === 'vendas' ? 'ativo' : '' ?>"
                <?= $selecao === 'vendas' ? 'aria-current="page"' : '' ?>>
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path
                        d="M16 21v-2a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v2m5-10a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm12 10v-2a4 4 0 0 0-3-3.87m-1-11.13a4 4 0 0 1" />
                </svg>
                <h1>Vendas</h1>
            </button>

        </nav>

        <!-- VISÃO GERAL -->
        <section class="visao-geral" id="painel" <?= $selecao !== 'painel' ? 'hidden' : '' ?>>

            <div class="titulo">
                <h1>Visão geral</h1>
                <p>Acompanhe as vendas, usuários e estoque.</p>
            </div>

            <div class="resumos">
                <div class="resumo"><h2>Receita</h2><p>R$ <?= number_format($receitaAprovada, 2, ',', '.') ?></p></div>
                <div class="resumo"><h2>Pedidos concluídos</h2><p><?= $pedidosConcluidos ?></p></div>
                <div class="resumo"><h2>Produtos ativos</h2><p><?= $produtosAtivos ?></p></div>
                <div class="resumo"><h2>Produtos acabando</h2><p><?= $produtosAcabando ?></p></div>
                <div class="resumo"><h2>Usuários ativos</h2><p><?= $totalUsuariosAtivos ?></p></div>
            </div>

            <section class="grafico" aria-label="Receita diária nos últimos sete dias">
                <h2>Receita diária - Últimos 7 dias</h2>
                <div class="barras">
                    <?php if ($maiorReceitaDiaria <= 0): ?>
                        <p class="estado-vazio">Nenhuma venda registrada nos últimos sete dias.</p>
                    <?php else: ?>
                        <?php foreach ($receitaDiaria as $diaReceita => $valorDia): ?>
                            <?php $alturaBarra = $valorDia > 0 ? max(4, (int) round($valorDia / $maiorReceitaDiaria * 100)) : 0; ?>
                            <div class="barra">
                                <span style="height: <?= $alturaBarra ?>%" title="<?= date('d/m', strtotime($diaReceita)) ?>: R$ <?= number_format($valorDia, 2, ',', '.') ?>" aria-label="<?= date('d/m', strtotime($diaReceita)) ?>: R$ <?= number_format($valorDia, 2, ',', '.') ?>"></span>
                                <p><?= date('d/m', strtotime($diaReceita)) ?></p>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>

            <section class="pedidos">
                <h2>Pedidos recentes</h2>
                <table>
                    <thead>
                        <tr>
                            <th class="coluna-tabela">Pedido</th>
                            <th class="coluna-tabela">Cliente</th>
                            <th class="coluna-tabela">Data</th>
                            <th class="coluna-tabela">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$pedidosRecentes): ?>
                            <tr><td class="celula-tabela" colspan="4">Nenhum pedido registrado.</td></tr>
                        <?php else: ?>
                            <?php foreach ($pedidosRecentes as $pedidoRecente): ?>
                                <?php
                                $statusRecente = (string) $pedidoRecente['status_pagamento'];
                                $statusRecenteLabel = [
                                    'aguardando_pagamento' => 'Aguardando aprovação',
                                    'pago' => 'Concluído',
                                    'recusado' => 'Recusado',
                                ][$statusRecente] ?? 'Status desconhecido';
                                $timestampRecente = strtotime((string) $pedidoRecente['data_pedido']);
                                ?>
                                <tr>
                                    <td class="celula-tabela">
                                        #<?= (int) $pedidoRecente['id_pedido'] ?>
                                        <small><?= htmlspecialchars($statusRecenteLabel, ENT_QUOTES, 'UTF-8') ?></small>
                                    </td>
                                    <td class="celula-tabela"><?= htmlspecialchars((string) $pedidoRecente['cliente'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="celula-tabela"><?= $timestampRecente === false ? '—' : date('d/m/Y H:i', $timestampRecente) ?></td>
                                    <td class="celula-tabela">R$ <?= number_format((float) $pedidoRecente['valor_total'], 2, ',', '.') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </section>

        </section>

        <!-- PRODUTOS E ESTOQUE -->
        <section class="produtos" id="produtos" <?= $selecao !== 'produtos' ? 'hidden' : '' ?>>

            <div class="titulo">
                <h1>Produtos e estoque</h1>
                <p>Cadastre jogos, controle as keys digitais e as unidades físicas.</p>
            </div>

            <?php if ($feedbackProdutos !== ''): ?>
                <p class="feedback-produtos" role="status"><?= htmlspecialchars($feedbackProdutos, ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>

            <section class="cadastro">
                <h2>Cadastrar produtos</h2>

                <form action="?secao=produtos#produtos" method="post">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_painel'], ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="acao" value="criar_jogo">
                    <div class="campos">

                        <div class="campo">
                            <label for="nome">Nome</label>
                            <input type="text" id="nome" name="nome" required>
                        </div>

                        <div class="campo">
                            <label for="marca">Marca</label>
                            <input type="text" id="marca" name="marca" required>
                        </div>

                        <div class="campo campo-categoria">
                            <div class="cabecalho-categoria">
                                <label for="categoria">Categoria</label>
                                <button class="botao-nova-categoria" type="button" aria-expanded="false" aria-controls="nova-categoria">+ Criar categoria</button>
                            </div>
                            <select id="categoria" name="categoria" required>
                                <option value="" selected disabled>Selecione uma categoria</option>
                                <option value="Ação">Ação</option>
                                <option value="Anime">Anime</option>
                                <option value="Aventura">Aventura</option>
                                <option value="Cooperativo">Cooperativo</option>
                                <option value="Faroeste">Faroeste</option>
                                <option value="Furtividade">Furtividade</option>
                                <option value="Hack And Slash">Hack And Slash</option>
                                <option value="Indie">Indie</option>
                                <option value="Lego">Lego</option>
                                <option value="Luta">Luta</option>
                                <option value="Esporte">Esporte</option>
                                <option value="Metroidvania">Metroidvania</option>
                                <option value="Mundo aberto">Mundo aberto</option>
                                <option value="Plataforma">Plataforma</option>
                                <option value="Rpg">Rpg</option>
                                <option value="Sobrevivencia">Sobrevivencia</option>
                                <option value="Soulslike">Soulslike</option>
                                <option value="Terror">Terror</option>
                            </select>
                            <div class="nova-categoria" id="nova-categoria" hidden>
                                <input type="text" id="nome-nova-categoria" placeholder="Nome da categoria" aria-label="Nome da nova categoria" maxlength="40">
                                <button class="salvar-categoria" type="button">Adicionar</button>
                                <button class="cancelar-categoria" type="button">Cancelar</button>
                            </div>
                        </div>

                        <div class="campo">
                            <label for="imagem">URL da imagem</label>
                            <input type="text" id="imagem" name="imagem" placeholder="./img/capa.jpg ou https://...">
                        </div>

                        <div class="campo">
                            <label for="plataformas">Plataformas</label>
                            <input type="text" id="plataformas" name="plataformas" placeholder="PC, PlayStation, Xbox" maxlength="255">
                        </div>

                        <div class="campo">
                            <label for="preco">Preço (R$)</label>
                            <input type="number" id="preco" name="preco" min="0.01" max="99999999.99" step="0.01" required>
                        </div>

                        <div class="campo">
                            <label for="tipo-midia">Mídia disponível</label>
                            <select id="tipo-midia" name="tipo_midia" required>
                                <option value="" selected disabled>Selecione a mídia</option>
                                <option value="digital">Digital</option>
                                <option value="fisico">Física</option>
                            </select>
                        </div>

                        <div class="campo">
                            <label for="estoque-inicial">Estoque inicial</label>
                            <input type="number" id="estoque-inicial" name="estoque_inicial" min="0" max="100000" value="25" required>
                        </div>

                    </div>

                    <div class="campo descricao">
                        <label for="descricao">Descrição</label>
                        <textarea id="descricao" name="descricao" rows="5" maxlength="5000"></textarea>
                    </div>

                    <label class="destaque-novo-jogo">
                        <input type="checkbox" name="destaque" value="1">
                        Exibir como jogo em destaque na página inicial
                    </label>
                    <p class="estoque-inicial">O estoque e o preço serão registrados para a mídia selecionada. Você pode atualizar o estoque na tabela.</p>
                    <button type="submit">Salvar produto</button>
                </form>
            </section>

            <section class="estoque">
                <h2>Estoque completo</h2>

                <div class="busca-estoque-produtos">
                    <label for="busca-produto-estoque">Buscar jogo</label>
                    <input type="search" id="busca-produto-estoque" placeholder="Nome, marca, categoria ou slug">
                    <span id="resultado-busca-produtos" aria-live="polite"><?= count($jogosPainel) ?> jogos cadastrados</span>
                </div>

                <div class="tabela-produtos">
                    <table>
                        <thead>
                            <tr>
                                <th class="coluna-tabela">Produto</th>
                                <th class="coluna-tabela">Gênero</th>
                                <th class="coluna-tabela">Preços</th>
                                <th class="coluna-tabela">Estoque / keys</th>
                                <th class="coluna-tabela">Status</th>
                                <th class="coluna-tabela">Destaque</th>
                                <th class="coluna-tabela coluna-acao">Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($jogosPainel as $jogoPainel): ?>
                                <?php
                                $precoOnline = $jogoPainel['preco_online'] !== null ? (float) $jogoPainel['preco_online'] : 0;
                                $precoFisico = $jogoPainel['preco_fisico'] !== null ? (float) $jogoPainel['preco_fisico'] : 0;
                                $precosOpcionais = (int) $jogoPainel['customizado'] === 1;
                                $termosBuscaProduto = implode(' ', [
                                    $jogoPainel['nome'],
                                    $jogoPainel['marca'],
                                    $jogoPainel['genero'],
                                    $jogoPainel['slug'],
                                ]);
                                ?>
                                <tr class="linha-produto" data-busca-produto="<?= htmlspecialchars($termosBuscaProduto, ENT_QUOTES, 'UTF-8') ?>">
                                    <td class="celula-tabela produto-admin">
                                        <strong><?= htmlspecialchars($jogoPainel['nome'], ENT_QUOTES, 'UTF-8') ?></strong>
                                        <small><?= htmlspecialchars($jogoPainel['marca'] ?: 'Abyss', ENT_QUOTES, 'UTF-8') ?></small>
                                    </td>
                                    <td class="celula-tabela"><?= htmlspecialchars($jogoPainel['genero'] ?: '—', ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="celula-tabela">
                                        <form method="post" action="?secao=produtos" class="form-preco-produto">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_painel'], ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="acao" value="atualizar_preco">
                                            <input type="hidden" name="slug" value="<?= htmlspecialchars($jogoPainel['slug'], ENT_QUOTES, 'UTF-8') ?>">
                                            <label>Online<input type="number" name="preco_online" min="0.01" max="99999999.99" step="0.01" value="<?= $jogoPainel['preco_online'] !== null ? number_format($precoOnline, 2, '.', '') : '' ?>" placeholder="<?= $precosOpcionais ? 'Indisponível' : 'Preço padrão' ?>" <?= $precosOpcionais ? '' : 'required' ?>></label>
                                            <label>Físico<input type="number" name="preco_fisico" min="0.01" max="99999999.99" step="0.01" value="<?= $jogoPainel['preco_fisico'] !== null ? number_format($precoFisico, 2, '.', '') : '' ?>" placeholder="<?= $precosOpcionais ? 'Indisponível' : 'Preço padrão' ?>" <?= $precosOpcionais ? '' : 'required' ?>></label>
                                            <button type="submit">Salvar preços</button>
                                        </form>
                                    </td>
                                    <td class="celula-tabela">
                                        <form method="post" action="?secao=produtos" class="form-estoque-produto">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_painel'], ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="acao" value="atualizar_estoque">
                                            <input type="hidden" name="slug" value="<?= htmlspecialchars($jogoPainel['slug'], ENT_QUOTES, 'UTF-8') ?>">
                                            <label>Online<input type="number" name="estoque_online" min="0" max="100000" value="<?= (int) $jogoPainel['estoque_online'] ?>" required></label>
                                            <label>Físico<input type="number" name="estoque_fisico" min="0" max="100000" value="<?= (int) $jogoPainel['estoque_fisico'] ?>" required></label>
                                            <button type="submit">Salvar</button>
                                        </form>
                                    </td>
                                    <td class="celula-tabela">
                                        <span class="status-produto <?= (int) $jogoPainel['ativo'] === 1 ? 'status-produto-ativo' : 'status-produto-inativo' ?>">
                                            <?= (int) $jogoPainel['ativo'] === 1 ? 'Ativo' : 'Desativado' ?>
                                        </span>
                                    </td>
                                    <td class="celula-tabela"><?= (int) $jogoPainel['destaque'] === 1 ? 'Sim' : 'Não' ?></td>
                                    <td class="celula-tabela acoes-produto">
                                        <form method="post" action="?secao=produtos">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_painel'], ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="slug" value="<?= htmlspecialchars($jogoPainel['slug'], ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="acao" value="alternar_ativo">
                                            <button type="submit"><?= (int) $jogoPainel['ativo'] === 1 ? 'Desativar' : 'Ativar' ?></button>
                                        </form>
                                        <form method="post" action="?secao=produtos">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_painel'], ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="slug" value="<?= htmlspecialchars($jogoPainel['slug'], ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="acao" value="alternar_destaque">
                                            <button type="submit"><?= (int) $jogoPainel['destaque'] === 1 ? 'Tirar destaque' : 'Destacar' ?></button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$jogosPainel): ?>
                                <tr><td class="celula-tabela" colspan="7">Nenhum jogo cadastrado.</td></tr>
                            <?php endif; ?>
                            <?php if ($jogosPainel): ?>
                                <tr id="sem-resultado-busca-produto" hidden>
                                    <td class="celula-tabela" colspan="7">Nenhum jogo corresponde à busca.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

        </section>

        <!-- USUÁRIOS -->
        <section class="usuarios" id="usuarios" <?= $selecao !== 'usuarios' ? 'hidden' : '' ?>>

            <div class="titulo">
                <h1>Usuários</h1>
                <p>Edite os dados, altere o acesso ou desative a conta.</p>
            </div>

            <section class="contas">
                <h2>Contas cadastradas</h2>

                <div class="busca-contas">
                    <label for="busca-usuario">Buscar contas</label>
                    <div class="campo-busca">
                        <select id="filtro-usuario" name="filtro-usuario" aria-label="Filtrar pesquisa por">
                            <option value="nome">Nome</option>
                            <option value="email">Email</option>
                            <option value="acesso">Acesso</option>
                        </select>
                        <input type="search" id="busca-usuario" name="busca-usuario" placeholder="Digite sua pesquisa">
                        <button type="button">Buscar</button>
                    </div>
                </div>

                <div class="tabela-usuarios">
                    <table>
                        <thead>
                            <tr>
                                <th class="coluna-tabela">Nome</th>
                                <th class="coluna-tabela">Email</th>
                                <th class="coluna-tabela">Acesso</th>
                                <th class="coluna-tabela">Status</th>
                                <th class="coluna-tabela">Justificativa</th>
                                <th class="coluna-tabela sem-borda">Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($usuariosPainel as $usuarioPainel): ?>
                                <?php
                                $linhaAtiva = (int) $usuarioPainel['ativo'] === 1;
                                $linhaTipo = $usuarioPainel['tipo'];
                                ?>
                                <tr class="linha-usuario" data-nome="<?= htmlspecialchars($usuarioPainel['nome'], ENT_QUOTES, 'UTF-8') ?>" data-email="<?= htmlspecialchars($usuarioPainel['email'], ENT_QUOTES, 'UTF-8') ?>" data-acesso="<?= htmlspecialchars($linhaTipo, ENT_QUOTES, 'UTF-8') ?>">
                                    <td class="celula-tabela"><?= htmlspecialchars($usuarioPainel['nome'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="celula-tabela"><?= htmlspecialchars($usuarioPainel['email'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="celula-tabela"><?= $linhaTipo === 'admin' ? 'Administrador' : 'Usuário' ?></td>
                                    <td class="celula-tabela"><span class="status <?= $linhaAtiva ? '' : 'status-inativo' ?>"><?= $linhaAtiva ? 'Ativa' : 'Desativada' ?></span></td>
                                    <td class="celula-tabela justificativa-usuario" title="<?= htmlspecialchars($usuarioPainel['justificativa_desativacao'] ?? '', ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($usuarioPainel['justificativa_desativacao'] ?? '—', ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="celula-tabela sem-borda">
                                        <button type="button" class="editar-usuario" data-id="<?= (int) $usuarioPainel['id_usuario'] ?>" data-nome="<?= htmlspecialchars($usuarioPainel['nome'], ENT_QUOTES, 'UTF-8') ?>" data-email="<?= htmlspecialchars($usuarioPainel['email'], ENT_QUOTES, 'UTF-8') ?>" data-tipo="<?= htmlspecialchars($linhaTipo, ENT_QUOTES, 'UTF-8') ?>" data-ativo="<?= $linhaAtiva ? '1' : '0' ?>" data-justificativa="<?= htmlspecialchars($usuarioPainel['justificativa_desativacao'] ?? '', ENT_QUOTES, 'UTF-8') ?>">Editar</button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$usuariosPainel): ?>
                                <tr><td class="celula-tabela" colspan="6">Nenhuma conta cadastrada.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($feedbackUsuarios !== ''): ?>
                    <p class="feedback-usuarios" role="status"><?= htmlspecialchars($feedbackUsuarios, ENT_QUOTES, 'UTF-8') ?></p>
                <?php endif; ?>
                <dialog class="modal-usuario" id="modal-editar-usuario" aria-labelledby="titulo-editar-usuario">
                    <form method="post" action="./painel.php?secao=usuarios" class="form-editar-usuario">
                        <input type="hidden" name="acao" value="editar_usuario">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_painel'], ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="id_usuario" id="editar-id-usuario">
                        <h2 id="titulo-editar-usuario">Editar conta</h2>
                        <label for="editar-nome-usuario">Nome</label>
                        <input type="text" name="nome" id="editar-nome-usuario" maxlength="30" required>
                        <label for="editar-email-usuario">E-mail</label>
                        <input type="email" name="email" id="editar-email-usuario" maxlength="150" required>
                        <label for="editar-tipo-usuario">Acesso</label>
                        <select name="tipo" id="editar-tipo-usuario" required>
                            <option value="usuario">Usuário</option>
                            <option value="admin">Administrador</option>
                        </select>
                        <label class="campo-ativo"><input type="checkbox" name="ativo" id="editar-ativo-usuario" value="1"> Conta ativa</label>
                        <div class="campo-justificativa">
                            <label for="editar-justificativa">Justificativa para desativar</label>
                            <textarea name="justificativa" id="editar-justificativa" rows="3" maxlength="1000"></textarea>
                        </div>
                        <div class="acoes-modal">
                            <button type="button" class="cancelar-edicao">Cancelar</button>
                            <button type="submit">Salvar alterações</button>
                        </div>
                    </form>
                </dialog>
            </section>

        </section>

        <!-- VENDAS -->
        <section class="vendas" id="vendas" <?= $selecao !== 'vendas' ? 'hidden' : '' ?>>

            <div class="titulo">
                <h1>Vendas</h1>
                <p>Receita e pedidos registrados.</p>
            </div>
            <?php if ($feedbackPagamentos !== ''): ?>
                <p class="feedback-pagamentos" role="status"><?= htmlspecialchars($feedbackPagamentos, ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>

            <div class="resumos">
                <div class="resumo"><h2>Receita aprovada</h2><p>R$ <?= number_format($receitaAprovada, 2, ',', '.') ?></p></div>
                <div class="resumo"><h2>Pedidos aprovados</h2><p><?= count($pedidosAprovados) ?></p></div>
                <div class="resumo"><h2>Aguardando validação</h2><p><?= count($pedidosPendentes) ?></p></div>
                <div class="resumo"><h2>Ticket médio</h2><p>R$ <?= number_format($ticketMedio, 2, ',', '.') ?></p></div>
            </div>

            <section class="historico-vendas gestao-pagamentos" aria-labelledby="titulo-pendentes">
                <h2 id="titulo-pendentes">Pagamentos aguardando aprovação</h2>
                <?php if (!$pedidosPendentes): ?>
                    <p class="estado-vazio">Não há pagamentos pendentes.</p>
                <?php else: ?>
                    <div class="tabela-vendas">
                        <table>
                            <thead>
                                <tr>
                                    <th class="coluna-tabela">Pedido / data</th>
                                    <th class="coluna-tabela">Cliente</th>
                                    <th class="coluna-tabela">Jogos</th>
                                    <th class="coluna-tabela">Valor</th>
                                    <th class="coluna-tabela">Pagamento</th>
                                    <th class="coluna-tabela">Validar</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($pedidosPendentes as $pedido): ?>
                                    <?php $idPedidoPainel = (int) $pedido['id_pedido']; ?>
                                    <tr id="pedido-<?= $idPedidoPainel ?>" class="<?= isset($_GET['pedido_id']) && (int) $_GET['pedido_id'] === $idPedidoPainel ? 'pedido-destacado' : '' ?>">
                                        <td class="celula-tabela">
                                            <strong>#<?= $idPedidoPainel ?></strong>
                                            <small><?= htmlspecialchars(date('d/m/Y H:i', strtotime((string) $pedido['data_pedido'])), ENT_QUOTES, 'UTF-8') ?></small>
                                        </td>
                                        <td class="celula-tabela">
                                            <?= htmlspecialchars($pedido['cliente'], ENT_QUOTES, 'UTF-8') ?>
                                            <small><?= htmlspecialchars($pedido['email'], ENT_QUOTES, 'UTF-8') ?></small>
                                        </td>
                                        <td class="celula-tabela"><?= htmlspecialchars($pedido['jogos'] ?: 'Itens indisponíveis', ENT_QUOTES, 'UTF-8') ?></td>
                                        <td class="celula-tabela">R$ <?= number_format((float) $pedido['valor_total'], 2, ',', '.') ?></td>
                                        <td class="celula-tabela">
                                            Conferência manual<small>Aprovação do administrador</small>
                                        </td>
                                        <td class="celula-tabela acoes-pagamento-admin">
                                            <form method="post" action="./painel.php?secao=vendas#pedido-<?= $idPedidoPainel ?>">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_painel'], ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="acao" value="revisar_pagamento">
                                                <input type="hidden" name="id_pedido" value="<?= $idPedidoPainel ?>">
                                                <input type="hidden" name="decisao" value="aprovar">
                                                <button type="submit" class="aprovar-pagamento">Aprovar</button>
                                            </form>
                                            <form method="post" action="./painel.php?secao=vendas#pedido-<?= $idPedidoPainel ?>">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_painel'], ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="acao" value="revisar_pagamento">
                                                <input type="hidden" name="id_pedido" value="<?= $idPedidoPainel ?>">
                                                <input type="hidden" name="decisao" value="recusar">
                                                <label class="sr-only" for="motivo-<?= $idPedidoPainel ?>">Motivo da recusa</label>
                                                <input id="motivo-<?= $idPedidoPainel ?>" name="motivo" maxlength="500" placeholder="Motivo obrigatório" required>
                                                <button type="submit" class="recusar-pagamento">Recusar</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>

            <section class="historico-vendas gestao-pagamentos">
                <h2>Histórico de pagamentos</h2>
                <div class="tabela-vendas">
                    <table>
                        <thead>
                            <tr>
                                <th class="coluna-tabela">Pedido</th>
                                <th class="coluna-tabela">Cliente / jogos</th>
                                <th class="coluna-tabela">Data</th>
                                <th class="coluna-tabela">Status / decisão</th>
                                <th class="coluna-tabela">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($historicoPagamentos as $pedido): ?>
                                <?php $pedidoPago = $pedido['status_pagamento'] === 'pago'; ?>
                                <tr>
                                    <td class="celula-tabela">#<?= (int) $pedido['id_pedido'] ?></td>
                                    <td class="celula-tabela">
                                        <?= htmlspecialchars($pedido['cliente'], ENT_QUOTES, 'UTF-8') ?>
                                        <small><?= htmlspecialchars($pedido['jogos'] ?: 'Itens indisponíveis', ENT_QUOTES, 'UTF-8') ?></small>
                                    </td>
                                    <td class="celula-tabela"><?= htmlspecialchars(date('d/m/Y H:i', strtotime((string) $pedido['data_pedido'])), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="celula-tabela">
                                        <?= $pedidoPago ? 'Pago' : 'Recusado' ?>
                                        <small><?= $pedido['validado_em'] ? htmlspecialchars(date('d/m/Y H:i', strtotime((string) $pedido['validado_em'])), ENT_QUOTES, 'UTF-8') : '' ?></small>
                                        <?php if (!$pedidoPago && $pedido['motivo_recusa']): ?>
                                            <small><?= htmlspecialchars($pedido['motivo_recusa'], ENT_QUOTES, 'UTF-8') ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td class="celula-tabela">R$ <?= number_format((float) $pedido['valor_total'], 2, ',', '.') ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$historicoPagamentos): ?>
                                <tr><td class="celula-tabela" colspan="5">Nenhum pagamento analisado ainda.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="historico-vendas gestao-pagamentos" id="keys">
                <h2>Estoque de keys digitais</h2>
                <p class="texto-keys-admin">Cadastre keys reais, uma por linha. Se o estoque digital estiver maior que as keys cadastradas, o sistema completa o saldo com keys ABYSS-DEMO fictícias, sem ativação de jogos reais. Keys reais são reservadas antes das demonstrativas.</p>
                <form method="post" action="./painel.php?secao=vendas#keys" class="form-keys-admin">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_painel'], ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="acao" value="cadastrar_keys">
                    <label for="slug-jogo-keys">Jogo</label>
                    <select id="slug-jogo-keys" name="slug_jogo" required>
                        <option value="">Selecione um jogo</option>
                        <?php foreach ($jogosPainel as $slugKey => $jogoKey): ?>
                            <option value="<?= htmlspecialchars($slugKey, ENT_QUOTES, 'UTF-8') ?>">
                                <?= htmlspecialchars($jogoKey['nome'], ENT_QUOTES, 'UTF-8') ?> — <?= $keysDisponiveis[$slugKey] ?? 0 ?> disponíveis
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <label for="linhas-keys">Keys (uma por linha)</label>
                    <textarea id="linhas-keys" name="keys" rows="5" maxlength="128000" required></textarea>
                    <button type="submit">Cadastrar keys</button>
                </form>
            </section>

            <section class="historico-vendas gestao-pagamentos" id="cupons">
                <h2>Cupons de desconto</h2>
                <p class="texto-keys-admin">Crie códigos promocionais e escolha o percentual de desconto. O cupom alice10 já está cadastrado com 10%.</p>
                <form method="post" action="./painel.php?secao=vendas#cupons" class="form-keys-admin">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_painel'], ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="acao" value="criar_cupom">
                    <label for="codigo-cupom">Código do cupom</label>
                    <input id="codigo-cupom" name="codigo_cupom" maxlength="32" pattern="[A-Za-z0-9][A-Za-z0-9_-]{2,31}" placeholder="Ex.: alice10" required>
                    <label for="desconto-percentual">Desconto (%)</label>
                    <input id="desconto-percentual" name="desconto_percentual" type="number" min="0.01" max="100" step="0.01" placeholder="10" required>
                    <button type="submit">Criar cupom</button>
                </form>

                <div class="tabela-vendas">
                    <table>
                        <thead>
                            <tr>
                                <th class="coluna-tabela">Código</th>
                                <th class="coluna-tabela">Desconto</th>
                                <th class="coluna-tabela">Status</th>
                                <th class="coluna-tabela">Criado em</th>
                                <th class="coluna-tabela">Ação</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($cuponsPainel as $cupomPainel): ?>
                                <?php $cupomAtivo = (int) $cupomPainel['ativo'] === 1; ?>
                                <tr>
                                    <td class="celula-tabela"><?= htmlspecialchars($cupomPainel['codigo'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="celula-tabela"><?= number_format((float) $cupomPainel['desconto_percentual'], 2, ',', '.') ?>%</td>
                                    <td class="celula-tabela"><?= $cupomAtivo ? 'Ativo' : 'Inativo' ?></td>
                                    <td class="celula-tabela"><?= htmlspecialchars(date('d/m/Y H:i', strtotime((string) $cupomPainel['criado_em'])), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="celula-tabela acoes-pagamento-admin">
                                        <form method="post" action="./painel.php?secao=vendas#cupons">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_painel'], ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="acao" value="alternar_cupom">
                                            <input type="hidden" name="id_cupom" value="<?= (int) $cupomPainel['id_cupom'] ?>">
                                            <button type="submit"><?= $cupomAtivo ? 'Desativar' : 'Ativar' ?></button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$cuponsPainel): ?>
                                <tr><td class="celula-tabela" colspan="5">Nenhum cupom cadastrado.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

        </section>

    </main>

    <script>
        function mudarSecao(secao) {
            const secoes = ['painel', 'produtos', 'usuarios', 'vendas'];

            // Impede a tentativa de abrir uma seção inexistente.
            if (!secoes.includes(secao)) {
                return;
            }

            // Esconde todas as seções.
            secoes.forEach(function (nome) {
                document.getElementById(nome).hidden = true;
            });

            // Exibe somente a seção escolhida.
            document.getElementById(secao).hidden = false;

            // Atualiza o botão ativo.
            document.querySelectorAll('.comeco button').forEach(function (botao) {
                botao.classList.remove('ativo');
                botao.removeAttribute('aria-current');
            });

            const botaoSelecionado = document.querySelector(
                `.comeco button[onclick="mudarSecao('${secao}')"]`
            );

            if (botaoSelecionado) {
                botaoSelecionado.classList.add('ativo');
                botaoSelecionado.setAttribute('aria-current', 'page');
            }
        }

        const seletorCategoria = document.querySelector('#categoria');
        const painelNovaCategoria = document.querySelector('#nova-categoria');
        const entradaNovaCategoria = document.querySelector('#nome-nova-categoria');
        const botaoAbrirCategoria = document.querySelector('.botao-nova-categoria');

        botaoAbrirCategoria.addEventListener('click', () => {
            const aberto = !painelNovaCategoria.hidden;
            painelNovaCategoria.hidden = aberto;
            botaoAbrirCategoria.setAttribute('aria-expanded', String(!aberto));
            if (!aberto) entradaNovaCategoria.focus();
        });

        document.querySelector('.cancelar-categoria').addEventListener('click', () => {
            painelNovaCategoria.hidden = true;
            entradaNovaCategoria.value = '';
            botaoAbrirCategoria.setAttribute('aria-expanded', 'false');
        });

        document.querySelector('.salvar-categoria').addEventListener('click', () => {
            const nomeCategoria = entradaNovaCategoria.value.trim();
            if (!nomeCategoria) {
                entradaNovaCategoria.focus();
                return;
            }

            const categoriaExistente = [...seletorCategoria.options].find((opcao) =>
                opcao.value.toLocaleLowerCase('pt-BR') === nomeCategoria.toLocaleLowerCase('pt-BR')
            );

            if (categoriaExistente) {
                seletorCategoria.value = categoriaExistente.value;
            } else {
                const novaOpcao = new Option(nomeCategoria, nomeCategoria, true, true);
                seletorCategoria.add(novaOpcao);
            }

            painelNovaCategoria.hidden = true;
            entradaNovaCategoria.value = '';
            botaoAbrirCategoria.setAttribute('aria-expanded', 'false');
        });


        const modalUsuario = document.querySelector('#modal-editar-usuario');
        const campoAtivo = document.querySelector('#editar-ativo-usuario');
        const campoJustificativa = document.querySelector('#editar-justificativa');
        const campoTipo = document.querySelector('#editar-tipo-usuario');
        const campoId = document.querySelector('#editar-id-usuario');
        const campoNome = document.querySelector('#editar-nome-usuario');
        const campoEmail = document.querySelector('#editar-email-usuario');
        const grupoJustificativa = document.querySelector('.campo-justificativa');

        document.querySelectorAll('.editar-usuario').forEach((botao) => {
            botao.addEventListener('click', () => {
                campoId.value = botao.dataset.id;
                campoNome.value = botao.dataset.nome;
                campoEmail.value = botao.dataset.email;
                campoTipo.value = botao.dataset.tipo;
                campoAtivo.checked = botao.dataset.ativo === '1';
                campoJustificativa.value = botao.dataset.justificativa;
                campoJustificativa.required = !campoAtivo.checked;
                grupoJustificativa.hidden = campoAtivo.checked;
                modalUsuario.showModal();
            });
        });

        campoAtivo.addEventListener('change', () => {
            campoJustificativa.required = !campoAtivo.checked;
            grupoJustificativa.hidden = campoAtivo.checked;
        });
        document.querySelector('.cancelar-edicao').addEventListener('click', () => modalUsuario.close());

        const campoBuscaUsuario = document.querySelector('#busca-usuario');
        const filtroUsuario = document.querySelector('#filtro-usuario');
        const botaoBuscaUsuario = document.querySelector('.campo-busca button');
        function filtrarUsuarios() {
            const termo = campoBuscaUsuario.value.trim().toLocaleLowerCase('pt-BR');
            const chave = filtroUsuario.value;
            document.querySelectorAll('.linha-usuario').forEach((linha) => {
                const valor = chave === 'acesso' ? linha.cells[2].textContent : linha.dataset[chave];
                linha.hidden = termo !== '' && !valor.toLocaleLowerCase('pt-BR').includes(termo);
            });
        }
        campoBuscaUsuario.addEventListener('input', filtrarUsuarios);
        filtroUsuario.addEventListener('change', filtrarUsuarios);
        botaoBuscaUsuario.addEventListener('click', filtrarUsuarios);

        const campoBuscaProdutos = document.querySelector('#busca-produto-estoque');
        if (campoBuscaProdutos) {
            const linhasProdutos = [...document.querySelectorAll('.linha-produto')];
            const linhaSemResultadoProduto = document.querySelector('#sem-resultado-busca-produto');
            const resultadoBuscaProdutos = document.querySelector('#resultado-busca-produtos');
            const normalizarBuscaProduto = (texto) =>
                texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('pt-BR');

            function filtrarProdutosEstoque() {
                const termo = normalizarBuscaProduto(campoBuscaProdutos.value.trim());
                let encontrados = 0;
                linhasProdutos.forEach((linha) => {
                    const corresponde = normalizarBuscaProduto(linha.dataset.buscaProduto).includes(termo);
                    linha.hidden = !corresponde;
                    if (corresponde) encontrados++;
                });
                if (linhaSemResultadoProduto) {
                    linhaSemResultadoProduto.hidden = termo === '' || encontrados > 0;
                }
                resultadoBuscaProdutos.textContent = termo
                    ? `${encontrados} ${encontrados === 1 ? 'jogo encontrado' : 'jogos encontrados'}`
                    : `${linhasProdutos.length} jogos cadastrados`;
            }

            campoBuscaProdutos.addEventListener('input', filtrarProdutosEstoque);
        }
    </script>

</body>

</html>
