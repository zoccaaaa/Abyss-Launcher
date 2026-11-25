<?php
// Endereços dos outros projetos. Ajuste se as pastas tiverem outro nome.
// Os cards do catálogo e a pesquisa abrem: $paginaJogo . "?id=<id do jogo>"
$paginaJogo       = "../jogo/index.php";
$paginaBiblioteca = "../biblioteca/index.php";
$paginaFavoritos = "../favoritos/index.php";
// Banco dos favoritos (projeto "favoritos"): a home só lê, para pintar o coração dos jogos favoritados
$ARQ_FAVORITOS = __DIR__ . "/../favoritos/data/favoritos.sqlite";
