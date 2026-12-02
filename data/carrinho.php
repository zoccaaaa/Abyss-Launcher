<?php

require_once __DIR__ . '/cupons.php';

function carrinhoCupomValido(?string $cupom, PDO $pdo): bool
{
    return cuponsBuscar($pdo, $cupom) !== null;
}

function carrinhoCalcularFrete(array $itens, ?string $cep): ?float
{
    $temFisico = false;
    foreach ($itens as $item) {
        if (($item['tipo'] ?? '') === 'fisico' && (int) ($item['qtd'] ?? 0) > 0) {
            $temFisico = true;
            break;
        }
    }

    if (!$temFisico) {
        return 0.0;
    }

    $cepNumerico = preg_replace('/\D/', '', (string) $cep);
    if (!preg_match('/^\d{8}$/', $cepNumerico)) {
        return null;
    }

    $faixa = (int) $cepNumerico[0];
    if ($faixa <= 3) {
        return 15.90;
    }
    if ($faixa <= 6) {
        return 25.90;
    }
    if ($faixa === 7) {
        return 22.90;
    }
    return 19.90;
}

function carrinhoResumo(array $itens, ?string $cupom, ?string $cep, PDO $pdo): array
{
    $subtotal = 0.0;
    foreach ($itens as $item) {
        $quantidade = max(0, (int) ($item['qtd'] ?? 0));
        $preco = max(0, (float) ($item['preco'] ?? 0));
        $subtotal += $preco * $quantidade;
    }

    $cupomEncontrado = cuponsBuscar($pdo, $cupom);
    $cupomAplicado = $cupomEncontrado !== null;
    $desconto = $cupomEncontrado !== null
        ? cuponsCalcularDesconto($subtotal, $cupomEncontrado['desconto_percentual'])
        : 0.0;
    $frete = carrinhoCalcularFrete($itens, $cep);
    $total = max(0, $subtotal - $desconto + ($frete ?? 0));

    return [
        'subtotal' => round($subtotal, 2),
        'desconto' => $desconto,
        'frete' => $frete,
        'total' => round($total, 2),
        'cupom_aplicado' => $cupomAplicado,
    ];
}

function carrinhoAdicionar(array &$itens, array $novoItem, int $estoqueDisponivel): array
{
    if ($estoqueDisponivel < 1) {
        return [false, 'Este formato está sem estoque no momento.'];
    }

    $tipo = ($novoItem['tipo'] ?? '') === 'digital' ? 'digital' : 'fisico';
    $id = (string) ($novoItem['id'] ?? '');
    $quantidadeTipo = carrinhoQuantidadeTipo($itens, $id, $tipo);
    if ($quantidadeTipo >= $estoqueDisponivel) {
        return [false, 'Você já atingiu o estoque disponível deste item.'];
    }

    $chave = implode('|', [
        $id,
        $tipo,
        $tipo === 'fisico' ? (string) ($novoItem['condicao'] ?? '') : '-',
        (string) ($novoItem['plataforma'] ?? ''),
    ]);

    if (isset($itens[$chave])) {
        $itens[$chave]['qtd'] = (int) $itens[$chave]['qtd'] + 1;
        return [true, 'Quantidade atualizada no carrinho.'];
    }

    $novoItem['qtd'] = 1;
    $itens[$chave] = $novoItem;
    return [true, 'Jogo adicionado ao carrinho.'];
}

function carrinhoQuantidadeTipo(array $itens, string $id, string $tipo, ?string $ignorarChave = null): int
{
    $quantidade = 0;
    foreach ($itens as $chave => $item) {
        if ($ignorarChave !== null && (string) $chave === $ignorarChave) {
            continue;
        }
        if ((string) ($item['id'] ?? '') === $id && ($item['tipo'] ?? '') === $tipo) {
            $quantidade += max(0, (int) ($item['qtd'] ?? 0));
        }
    }
    return $quantidade;
}

function carrinhoDinheiro(float $valor): string
{
    return 'R$ ' . number_format($valor, 2, ',', '.');
}
