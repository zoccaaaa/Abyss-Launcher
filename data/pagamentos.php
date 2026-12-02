<?php

require_once __DIR__ . '/carrinho.php';
require_once __DIR__ . '/inventario.php';

function pagamentosInserirNotificacao(
    PDO $pdo,
    int $usuarioId,
    string $tipo,
    string $titulo,
    string $descricao,
    ?int $pedidoId = null
): void {
    $consulta = $pdo->prepare(
        'INSERT INTO notificacoes (id_usuario, tipo, titulo, descricao, id_pedido)
         VALUES (:usuario, :tipo, :titulo, :descricao, :pedido)'
    );
    $consulta->execute([
        'usuario' => $usuarioId,
        'tipo' => $tipo,
        'titulo' => $titulo,
        'descricao' => $descricao,
        'pedido' => $pedidoId,
    ]);
}

function pagamentosTextoLimitado(string $texto, int $limite): string
{
    return function_exists('mb_substr')
        ? mb_substr($texto, 0, $limite, 'UTF-8')
        : substr($texto, 0, $limite);
}

function pagamentosCompletarKeysDemonstracao(PDO $pdo, int $jogoId, int $estoqueOnline): void
{
    if ($jogoId < 1 || $estoqueOnline < 1) {
        return;
    }

    $contarKeys = $pdo->prepare('SELECT COUNT(*) FROM chaves_jogo WHERE id_jogo=:jogo');
    $contarKeys->execute(['jogo' => $jogoId]);
    $keysCadastradas = (int) $contarKeys->fetchColumn();
    $faltantes = $estoqueOnline - $keysCadastradas;
    if ($faltantes < 1) {
        return;
    }

    $inserirKey = $pdo->prepare(
        'INSERT INTO chaves_jogo (id_jogo, chave)
         VALUES (:jogo, :chave)'
    );
    for ($i = 0; $i < $faltantes; $i++) {
        $inserirKey->execute([
            'jogo' => $jogoId,
            'chave' => 'ABYSS-DEMO-GAME-' . $jogoId . '-' . strtoupper(bin2hex(random_bytes(6))),
        ]);
    }
}

function pagamentosAdicionarChaves(PDO $pdo, int $adminId, string $slug, string $linhas): int
{
    $chaves = [];
    foreach (preg_split('/\R/u', $linhas) ?: [] as $linha) {
        $chave = trim($linha);
        if ($chave === '') {
            continue;
        }
        if (strlen($chave) > 255 || preg_match('/[\x00-\x1F\x7F]/', $chave)) {
            throw new InvalidArgumentException('Cada key deve ter até 255 caracteres e não pode conter caracteres de controle.');
        }
        if (stripos($chave, 'ABYSS-DEMO-') === 0) {
            throw new InvalidArgumentException('O prefixo ABYSS-DEMO é reservado para keys de demonstração.');
        }
        if (in_array($chave, $chaves, true)) {
            throw new InvalidArgumentException('A lista contém a mesma key mais de uma vez.');
        }
        $chaves[] = $chave;
    }

    if ($adminId < 1 || trim($slug) === '' || !$chaves || count($chaves) > 500) {
        throw new InvalidArgumentException('Selecione um jogo e informe entre 1 e 500 keys.');
    }

    $pdo->beginTransaction();
    try {
        $validarAdmin = $pdo->prepare(
            "SELECT id_usuario FROM usuarios
             WHERE id_usuario=:admin AND tipo='admin' AND ativo=1 LIMIT 1 FOR UPDATE"
        );
        $validarAdmin->execute(['admin' => $adminId]);
        if (!$validarAdmin->fetch()) {
            throw new RuntimeException('Somente um administrador ativo pode cadastrar keys.');
        }

        $buscarJogo = $pdo->prepare('SELECT id_jogo FROM jogos WHERE slug=:slug LIMIT 1 FOR UPDATE');
        $buscarJogo->execute(['slug' => $slug]);
        $jogo = $buscarJogo->fetch();
        if (!$jogo) {
            throw new RuntimeException('O jogo selecionado não foi encontrado.');
        }

        $inserir = $pdo->prepare(
            'INSERT INTO chaves_jogo (id_jogo, chave, criada_por)
             VALUES (:jogo, :chave, :admin)'
        );
        foreach ($chaves as $chave) {
            try {
                $inserir->execute([
                    'jogo' => (int) $jogo['id_jogo'],
                    'chave' => $chave,
                    'admin' => $adminId,
                ]);
            } catch (PDOException $erro) {
                if ($erro->getCode() === '23000') {
                    throw new RuntimeException('Uma das keys já está cadastrada para este jogo.', 0, $erro);
                }
                throw $erro;
            }
        }

        $pdo->commit();
        return count($chaves);
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $erro;
    }
}

function pagamentosCriarPedido(
    PDO $pdo,
    int $usuarioId,
    array $itensCarrinho,
    ?string $cupom,
    ?string $cep
): int {
    if ($usuarioId < 1 || !$itensCarrinho) {
        throw new RuntimeException('O carrinho está vazio ou a sessão do cliente expirou.');
    }

    cuponsPreparar($pdo);
    $catalogo = require dirname(__DIR__) . '/jogos.php';
    $pdo->beginTransaction();

    try {
        $admins = $pdo->query("SELECT id_usuario FROM usuarios WHERE tipo='admin' AND ativo=1")
            ->fetchAll(PDO::FETCH_COLUMN);
        if (!$admins) {
            throw new RuntimeException('Não há administrador ativo para validar o pagamento.');
        }

        $buscarJogo = $pdo->prepare(
            'SELECT id_jogo, slug, nome, ativo, estoque_online, estoque_fisico, preco_online, preco_fisico
             FROM jogos WHERE slug=:slug LIMIT 1 FOR UPDATE'
        );
        $jogosBloqueados = [];
        $itensPedido = [];
        $itensResumo = [];
        $temMidiaFisica = false;

        foreach ($itensCarrinho as $item) {
            if (!is_array($item) || !is_string($item['id'] ?? null)) {
                throw new RuntimeException('Um item do carrinho está inválido. Revise o pedido.');
            }

            $slug = inventarioSlugCanonico(trim($item['id']));
            if ($slug === '') {
                throw new RuntimeException('Um jogo do carrinho não foi identificado.');
            }
            if (!isset($jogosBloqueados[$slug])) {
                $buscarJogo->execute(['slug' => $slug]);
                $jogo = $buscarJogo->fetch();
                if (!$jogo || (int) $jogo['ativo'] !== 1) {
                    throw new RuntimeException('Um dos jogos foi desativado. Revise o carrinho.');
                }
                $jogosBloqueados[$slug] = [
                    'jogo' => $jogo,
                    'online' => (int) $jogo['estoque_online'],
                    'fisico' => (int) $jogo['estoque_fisico'],
                ];
            }

            $quantidade = filter_var($item['qtd'] ?? null, FILTER_VALIDATE_INT);
            if ($quantidade === false || $quantidade < 1) {
                throw new RuntimeException('A quantidade de um item é inválida.');
            }

            $tipo = $item['tipo'] ?? '';
            if (!in_array($tipo, ['digital', 'fisico'], true)) {
                throw new RuntimeException('O formato de um item do carrinho é inválido.');
            }
            if ($tipo === 'fisico') {
                $temMidiaFisica = true;
            }

            $jogo = $jogosBloqueados[$slug]['jogo'];
            $dadosCatalogo = $catalogo[$slug] ?? [];
            $condicao = null;
            if ($tipo === 'digital') {
                $preco = $jogo['preco_online'] !== null
                    ? (float) $jogo['preco_online']
                    : (float) ($dadosCatalogo['digital'] ?? 0);
                $colunaEstoque = 'online';
            } else {
                $condicaoRecebida = strtolower(trim((string) ($item['condicao'] ?? '')));
                $condicao = strpos($condicaoRecebida, 'semi') !== false ? 'Seminovo' : 'Lacrado';
                $precoFisicoBase = $jogo['preco_fisico'] !== null
                    ? (float) $jogo['preco_fisico']
                    : (float) ($dadosCatalogo['condicoes']['lacrado']['preco'] ?? 0);
                $preco = $condicao === 'Seminovo'
                    ? (float) ($dadosCatalogo['condicoes']['seminovo']['preco'] ?? $precoFisicoBase)
                    : $precoFisicoBase;
                $colunaEstoque = 'fisico';
            }

            if (!is_finite($preco) || $preco <= 0) {
                throw new RuntimeException('O preço de ' . $jogo['nome'] . ' está indisponível.');
            }
            if ($jogosBloqueados[$slug][$colunaEstoque] < $quantidade) {
                throw new RuntimeException('Não há estoque suficiente de ' . $jogo['nome'] . '.');
            }
            $jogosBloqueados[$slug][$colunaEstoque] -= $quantidade;

            $plataforma = pagamentosTextoLimitado(trim((string) ($item['plataforma'] ?? '')), 100);
            $itensPedido[] = [
                'id_jogo' => (int) $jogo['id_jogo'],
                'nome' => (string) $jogo['nome'],
                'tipo' => $tipo,
                'condicao' => $condicao,
                'plataforma' => $plataforma,
                'quantidade' => $quantidade,
                'preco' => round($preco, 2),
                'estoque_online_inicial' => (int) $jogo['estoque_online'],
            ];
            $itensResumo[] = [
                'tipo' => $tipo,
                'qtd' => $quantidade,
                'preco' => $preco,
            ];
        }

        $resumo = carrinhoResumo($itensResumo, $cupom, $cep, $pdo);
        if ($resumo['frete'] === null) {
            throw new RuntimeException('Cadastre um CEP válido no perfil para calcular a entrega física.');
        }

        $total = (float) $resumo['total'];
        if ($total <= 0) {
            throw new RuntimeException('O valor do pedido precisa ser maior que zero.');
        }

        $buscarCliente = $pdo->prepare('SELECT nome FROM usuarios WHERE id_usuario=:usuario AND ativo=1 LIMIT 1');
        $buscarCliente->execute(['usuario' => $usuarioId]);
        $cliente = $buscarCliente->fetch();
        if (!$cliente) {
            throw new RuntimeException('Sua conta não está mais ativa. Entre novamente.');
        }

        $criarPedido = $pdo->prepare(
            "INSERT INTO pedidos (id_usuario, valor_total, status_pagamento, valor_pix)
             VALUES (:usuario, :total, 'aguardando_pagamento', :valor_pix)"
        );
        $criarPedido->execute([
            'usuario' => $usuarioId,
            'total' => number_format($total, 2, '.', ''),
            'valor_pix' => $temMidiaFisica ? '0.00' : '0.01',
        ]);
        $pedidoId = (int) $pdo->lastInsertId();
        $criarItem = $pdo->prepare(
            'INSERT INTO itens_pedido
                (id_pedido, id_jogo, quantidade, tipo, condicao, plataforma, preco_unitario)
             VALUES (:pedido, :jogo, :quantidade, :tipo, :condicao, :plataforma, :preco)'
        );
        $reservarChaves = $pdo->prepare(
            "SELECT id_chave FROM chaves_jogo
             WHERE id_jogo=:jogo AND status='disponivel'
             ORDER BY (chave LIKE 'ABYSS-DEMO-%') ASC, id_chave
             LIMIT :limite FOR UPDATE"
        );
        $atualizarChave = $pdo->prepare(
            "UPDATE chaves_jogo
             SET status='reservada', id_pedido=:pedido, id_item_pedido=:item, reservada_em=NOW()
             WHERE id_chave=:chave AND status='disponivel'"
        );
        foreach ($itensPedido as $itemPedido) {
            $criarItem->execute([
                'pedido' => $pedidoId,
                'jogo' => $itemPedido['id_jogo'],
                'quantidade' => $itemPedido['quantidade'],
                'tipo' => $itemPedido['tipo'],
                'condicao' => $itemPedido['condicao'],
                'plataforma' => $itemPedido['plataforma'],
                'preco' => number_format($itemPedido['preco'], 2, '.', ''),
            ]);
            $itemPedidoId = (int) $pdo->lastInsertId();

            if ($itemPedido['tipo'] === 'digital') {
                pagamentosCompletarKeysDemonstracao(
                    $pdo,
                    (int) $itemPedido['id_jogo'],
                    (int) $itemPedido['estoque_online_inicial']
                );
                $reservarChaves->bindValue(':jogo', $itemPedido['id_jogo'], PDO::PARAM_INT);
                $reservarChaves->bindValue(':limite', $itemPedido['quantidade'], PDO::PARAM_INT);
                $reservarChaves->execute();
                $chaves = $reservarChaves->fetchAll(PDO::FETCH_COLUMN);
                if (count($chaves) !== $itemPedido['quantidade']) {
                    throw new RuntimeException('Não há keys digitais cadastradas em quantidade suficiente. Peça ao administrador para atualizar o estoque de keys.');
                }
                foreach ($chaves as $chaveId) {
                    $atualizarChave->execute([
                        'pedido' => $pedidoId,
                        'item' => $itemPedidoId,
                        'chave' => (int) $chaveId,
                    ]);
                    if ($atualizarChave->rowCount() !== 1) {
                        throw new RuntimeException('Não foi possível reservar uma key digital. Tente novamente.');
                    }
                }
            }

        }

        $atualizarEstoque = $pdo->prepare(
            'UPDATE jogos
             SET estoque_online=:online, estoque_fisico=:fisico, estoque=:total
             WHERE id_jogo=:jogo'
        );
        foreach ($jogosBloqueados as $estadoEstoque) {
            $atualizarEstoque->execute([
                'online' => $estadoEstoque['online'],
                'fisico' => $estadoEstoque['fisico'],
                'total' => $estadoEstoque['online'] + $estadoEstoque['fisico'],
                'jogo' => (int) $estadoEstoque['jogo']['id_jogo'],
            ]);
        }

        $criarHistorico = $pdo->prepare(
            'INSERT INTO pedido_status_historico (id_pedido, status_anterior, status_novo, id_admin, observacao)
             VALUES (:pedido, NULL, :status, NULL, :observacao)'
        );
        $criarHistorico->execute([
            'pedido' => $pedidoId,
            'status' => 'aguardando_pagamento',
            'observacao' => 'Pedido criado; aguardando validação manual do pagamento.',
        ]);

        $titulosJogos = array_values(array_unique(array_column($itensPedido, 'nome')));
        $listaJogos = pagamentosTextoLimitado(implode(', ', $titulosJogos), 300);
        $valorFormatado = 'R$ ' . number_format($total, 2, ',', '.');
        $descricaoAdmin = pagamentosTextoLimitado(
            'Cliente: ' . $cliente['nome'] . ' | Jogo(s): ' . $listaJogos . ' | Valor: ' . $valorFormatado . ' | Status: Aguardando pagamento.',
            500
        );
        $notificarAdmins = $pdo->prepare(
            "INSERT INTO notificacoes (id_usuario, tipo, titulo, descricao, id_pedido)
             SELECT id_usuario, 'pagamento_pendente', :titulo, :descricao, :pedido
             FROM usuarios WHERE tipo='admin' AND ativo=1"
        );
        $notificarAdmins->execute([
            'titulo' => 'Novo pagamento aguardando validação',
            'descricao' => $descricaoAdmin,
            'pedido' => $pedidoId,
        ]);
        if ($temMidiaFisica) {
            pagamentosInserirNotificacao(
                $pdo,
                $usuarioId,
                'pedido_fisico_recebido',
                'Pedido de mídia física recebido',
                'Recebemos seu pedido #' . $pedidoId . '. A aprovação manual continua normalmente; após a validação, a mídia seguirá para envio. Acompanhe o andamento pela biblioteca.',
                $pedidoId
            );
        } else {
            pagamentosInserirNotificacao(
                $pdo,
                $usuarioId,
                'pedido_pendente',
                'Pagamento aguardando aprovação',
                'O pedido #' . $pedidoId . ' foi registrado. O PIX de demonstração é R$ 0,01; aguarde a validação manual. Nenhuma key foi liberada.',
                $pedidoId
            );
        }

        $pdo->commit();
        return $pedidoId;
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $erro;
    }
}

function pagamentosDecidirPedido(
    PDO $pdo,
    int $pedidoId,
    int $adminId,
    string $decisao,
    string $motivo = ''
): void {
    if ($pedidoId < 1 || $adminId < 1 || !in_array($decisao, ['aprovar', 'recusar'], true)) {
        throw new InvalidArgumentException('A decisão de pagamento é inválida.');
    }

    $motivo = pagamentosTextoLimitado(trim($motivo), 500);
    if ($decisao === 'recusar' && $motivo === '') {
        throw new InvalidArgumentException('Informe o motivo da recusa.');
    }

    $pdo->beginTransaction();
    try {
        $validarAdmin = $pdo->prepare(
            "SELECT id_usuario FROM usuarios
             WHERE id_usuario=:admin AND tipo='admin' AND ativo=1 LIMIT 1 FOR UPDATE"
        );
        $validarAdmin->execute(['admin' => $adminId]);
        if (!$validarAdmin->fetch()) {
            throw new RuntimeException('Somente um administrador ativo pode validar pagamentos.');
        }

        $buscarPedido = $pdo->prepare(
            'SELECT id_usuario, valor_total, status_pagamento
             FROM pedidos WHERE id_pedido=:pedido LIMIT 1 FOR UPDATE'
        );
        $buscarPedido->execute(['pedido' => $pedidoId]);
        $pedido = $buscarPedido->fetch();
        if (!$pedido) {
            throw new RuntimeException('O pedido não foi encontrado.');
        }
        if ($pedido['status_pagamento'] !== 'aguardando_pagamento') {
            throw new RuntimeException('Este pedido já foi analisado e não pode ser alterado novamente.');
        }

        $buscarItens = $pdo->prepare(
            'SELECT id_itens_pedido, id_jogo, quantidade, tipo
             FROM itens_pedido WHERE id_pedido=:pedido ORDER BY id_itens_pedido FOR UPDATE'
        );
        $buscarItens->execute(['pedido' => $pedidoId]);
        $itens = $buscarItens->fetchAll();
        if (!$itens) {
            throw new RuntimeException('O pedido não possui itens para validar.');
        }

        if ($decisao === 'aprovar') {
            $buscarReservas = $pdo->prepare(
                "SELECT id_chave, id_item_pedido
                 FROM chaves_jogo WHERE id_pedido=:pedido AND status='reservada'
                 ORDER BY id_chave FOR UPDATE"
            );
            $buscarReservas->execute(['pedido' => $pedidoId]);
            $chavesPorItem = [];
            foreach ($buscarReservas->fetchAll() as $chave) {
                $chavesPorItem[(int) $chave['id_item_pedido']][] = (int) $chave['id_chave'];
            }

            $liberarChave = $pdo->prepare(
                "UPDATE chaves_jogo
                 SET status='liberada', id_usuario=:usuario, liberada_em=NOW()
                 WHERE id_chave=:chave AND id_pedido=:pedido AND id_item_pedido=:item
                   AND id_usuario IS NULL AND status='reservada'"
            );
            foreach ($itens as $item) {
                if ($item['tipo'] === null) {
                    throw new RuntimeException('O pedido contém um item legado sem tipo de entrega e precisa ser revisado manualmente.');
                }
                if ($item['tipo'] !== 'digital') {
                    continue;
                }

                $chaves = $chavesPorItem[(int) $item['id_itens_pedido']] ?? [];
                if (count($chaves) !== (int) $item['quantidade']) {
                    throw new RuntimeException('O pedido não possui uma key reservada para cada unidade digital.');
                }
                foreach ($chaves as $chaveId) {
                    $liberarChave->execute([
                        'chave' => $chaveId,
                        'pedido' => $pedidoId,
                        'item' => (int) $item['id_itens_pedido'],
                        'usuario' => (int) $pedido['id_usuario'],
                    ]);
                    if ($liberarChave->rowCount() !== 1) {
                        throw new RuntimeException('Uma key deixou de estar reservada. Nenhuma alteração foi aplicada.');
                    }
                }

            }
        } else {
            $estoquesRestaurar = [];
            foreach ($itens as $item) {
                if ($item['tipo'] === null) {
                    continue;
                }
                $jogoId = (int) $item['id_jogo'];
                if (!isset($estoquesRestaurar[$jogoId])) {
                    $estoquesRestaurar[$jogoId] = ['online' => 0, 'fisico' => 0];
                }
                $coluna = $item['tipo'] === 'digital' ? 'online' : 'fisico';
                $estoquesRestaurar[$jogoId][$coluna] += (int) $item['quantidade'];
            }

            $restaurarEstoque = $pdo->prepare(
                'UPDATE jogos
                 SET estoque_online=estoque_online + :online,
                     estoque_fisico=estoque_fisico + :fisico,
                     estoque=estoque + :total
                 WHERE id_jogo=:jogo'
            );
            foreach ($estoquesRestaurar as $jogoId => $quantidades) {
                $restaurarEstoque->execute([
                    'online' => $quantidades['online'],
                    'fisico' => $quantidades['fisico'],
                    'total' => $quantidades['online'] + $quantidades['fisico'],
                    'jogo' => $jogoId,
                ]);
            }

            $liberarReservas = $pdo->prepare(
                "UPDATE chaves_jogo
                 SET status='disponivel', id_pedido=NULL, id_item_pedido=NULL, id_usuario=NULL, reservada_em=NULL
                 WHERE id_pedido=:pedido AND status='reservada'"
            );
            $liberarReservas->execute(['pedido' => $pedidoId]);
        }

        $novoStatus = $decisao === 'aprovar' ? 'pago' : 'recusado';
        $atualizarPedido = $pdo->prepare(
            'UPDATE pedidos
             SET status_pagamento=:status, validado_por=:admin, validado_em=NOW(), motivo_recusa=:motivo
             WHERE id_pedido=:pedido AND status_pagamento=:pendente'
        );
        $atualizarPedido->execute([
            'status' => $novoStatus,
            'admin' => $adminId,
            'motivo' => $decisao === 'recusar' ? $motivo : null,
            'pedido' => $pedidoId,
            'pendente' => 'aguardando_pagamento',
        ]);
        if ($atualizarPedido->rowCount() !== 1) {
            throw new RuntimeException('O status do pedido mudou. Atualize a página antes de tentar novamente.');
        }

        $historico = $pdo->prepare(
            'INSERT INTO pedido_status_historico (id_pedido, status_anterior, status_novo, id_admin, observacao)
             VALUES (:pedido, :anterior, :novo, :admin, :observacao)'
        );
        $historico->execute([
            'pedido' => $pedidoId,
            'anterior' => 'aguardando_pagamento',
            'novo' => $novoStatus,
            'admin' => $adminId,
            'observacao' => $decisao === 'recusar' ? $motivo : 'Pagamento validado manualmente.',
        ]);

        if ($decisao === 'aprovar') {
            pagamentosInserirNotificacao(
                $pdo,
                (int) $pedido['id_usuario'],
                'pagamento_aprovado',
                'Pagamento aprovado',
                'O pagamento do pedido #' . $pedidoId . ' foi aprovado manualmente.',
                $pedidoId
            );
            $temKeyLiberada = false;
            foreach ($itens as $item) {
                if ($item['tipo'] === 'digital') {
                    $temKeyLiberada = true;
                    break;
                }
            }
            if ($temKeyLiberada) {
                pagamentosInserirNotificacao(
                    $pdo,
                    (int) $pedido['id_usuario'],
                    'key_liberada',
                    'Key liberada na biblioteca',
                    'As keys digitais do pedido #' . $pedidoId . ' já estão disponíveis na sua biblioteca.',
                    $pedidoId
                );
            }
        } else {
            pagamentosInserirNotificacao(
                $pdo,
                (int) $pedido['id_usuario'],
                'pagamento_recusado',
                'Pagamento recusado',
                'O pagamento do pedido #' . $pedidoId . ' foi recusado. Motivo: ' . $motivo,
                $pedidoId
            );
        }

        $pdo->commit();
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $erro;
    }
}
