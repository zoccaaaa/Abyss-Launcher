<?php
// Endereços dos outros projetos. Ajuste se as pastas tiverem outro nome.
// Os cards do catálogo e a pesquisa abrem: $paginaJogo . "?id=<id do jogo>"
$paginaJogo       = "../jogo/index.php";
$paginaBiblioteca = "../biblioteca/index.php";

// Procura a pasta do projeto de favoritos (a que tem o db.php). Se a sua tiver outro nome, acrescente aqui.
$favoritosOk = false;
$paginaFavoritos = "#";
$apiFavoritos = "";
$dbFavoritos = "";
foreach (["../favoritos", "favoritos", "../Favoritos", "../favoritos__3_", "../Abyss-Favoritos"] as $pastaFav) {
    if (is_file(__DIR__ . "/" . $pastaFav . "/db.php")) {
        $favoritosOk     = true;
        $paginaFavoritos = $pastaFav . "/index.php";
        $apiFavoritos    = $pastaFav . "/api.php";     // alterna favorito sem recarregar a página
        $dbFavoritos     = __DIR__ . "/" . $pastaFav . "/db.php";
        break;
    }
}
unset($pastaFav);
