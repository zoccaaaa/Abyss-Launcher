<?php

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
    if (!in_array($col, $cols, true)) $pdo->exec("ALTER TABLE favoritos ADD COLUMN $col $tp");   
  }
  return $pdo;
}
