<?php
// Banco SQLite dos favoritos: data/favoritos.sqlite (criado sozinho na primeira vez).
// Precisa da extensão pdo_sqlite ativa no PHP (php.ini: extension=pdo_sqlite) e da pasta data/ com permissão de escrita.
function bancoFavoritos(): PDO {
  $pdo = new PDO('sqlite:' . __DIR__ . '/data/favoritos.sqlite');
  $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
  $pdo->exec('CREATE TABLE IF NOT EXISTS favoritos (
    jogo_id     TEXT PRIMARY KEY,
    titulo      TEXT NOT NULL,
    imagem      TEXT NOT NULL,
    criado_em   TEXT NOT NULL,
    genero      TEXT,
    plataformas TEXT,
    preco       REAL
  )');
  $cols = array_column($pdo->query('PRAGMA table_info(favoritos)')->fetchAll(PDO::FETCH_ASSOC), 'name');
  foreach (['genero' => 'TEXT', 'plataformas' => 'TEXT', 'preco' => 'REAL'] as $col => $tp) {
    if (!in_array($col, $cols, true)) $pdo->exec("ALTER TABLE favoritos ADD COLUMN $col $tp");   // bancos criados antes desta versão
  }
  return $pdo;
}
