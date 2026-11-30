<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/conexao.php';
require_once __DIR__ . '/inventario.php';

header('Content-Type: application/json; charset=utf-8');

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ids'])) {
        if (usuarioFavoritosAtual() === null) {
            echo json_encode(['ids' => []], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $ids = array_values(array_map(
            static fn ($favorito) => inventarioSlugCanonico((string) ($favorito['jogo_id'] ?? '')),
            lerFavoritos()
        ));
        echo json_encode(['ids' => array_values(array_unique(array_filter($ids)))], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['erro' => 'Método não permitido.']);
        exit;
    }

    if (usuarioFavoritosAtual() === null) {
        http_response_code(401);
        echo json_encode(['erro' => 'Você precisa fazer login para acessar esse recurso.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $idJogo = $_POST['id'] ?? '';
    if (!is_string($idJogo) || $idJogo === '') {
        http_response_code(400);
        echo json_encode(['erro' => 'Jogo inválido.']);
        exit;
    }
    $idJogo = inventarioSlugCanonico($idJogo);

    $catalogo = (static function (): array {
        include __DIR__ . '/jogos.php';
        return isset($jogos) && is_array($jogos) ? $jogos : [];
    })();
    $catalogo = inventarioMesclarCatalogo($catalogo, $conn);
    $jogo = null;
    foreach ($catalogo as $item) {
        if (inventarioSlugCanonico((string) ($item['id'] ?? '')) === $idJogo) {
            $jogo = $item;
            break;
        }
    }

    if ($jogo === null) {
        http_response_code(404);
        echo json_encode(['erro' => 'Jogo não encontrado.']);
        exit;
    }

    $resultado = alterarFavoritos(static function (array $favoritos) use ($idJogo, $jogo): array {
        $removido = false;
        foreach ($favoritos as $indice => $favorito) {
            if (inventarioSlugCanonico((string) ($favorito['jogo_id'] ?? '')) === $idJogo) {
                unset($favoritos[$indice]);
                $removido = true;
            }
        }
        if ($removido) {
            return ['itens' => array_values($favoritos), 'resultado' => false];
        }

        $preco = null;
        if (preg_match('/([0-9.]+,[0-9]{2})/', (string) ($jogo['preco'] ?? ''), $match)) {
            $preco = (float) str_replace(',', '.', str_replace('.', '', $match[1]));
        }
        $separador = '/\s*(?:\x{2022}|\x{00B7})\s*/u';
        $favoritos[] = [
            'jogo_id' => $idJogo,
            'titulo' => (string) ($jogo['nome'] ?? $idJogo),
            'imagem' => (string) ($jogo['img'] ?? ''),
            'criado_em' => date('c'),
            'genero' => preg_replace($separador, ', ', (string) ($jogo['generos'] ?? '')),
            'plataformas' => preg_replace($separador, ', ', (string) ($jogo['plataformas'] ?? '')),
            'preco' => $preco,
        ];
        return ['itens' => $favoritos, 'resultado' => true];
    });

    echo json_encode(['favoritado' => $resultado, 'id' => $idJogo], JSON_UNESCAPED_UNICODE);
} catch (Throwable $erro) {
    http_response_code(500);
    echo json_encode(['erro' => 'Não foi possível atualizar os favoritos.']);
    error_log('Falha ao atualizar favoritos: ' . $erro->getMessage());
}
