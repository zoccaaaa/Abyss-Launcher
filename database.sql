CREATE DATABASE IF NOT EXISTS projetofinal
    CHARACTER SET utf8mb4;

USE projetofinal;

CREATE TABLE IF NOT EXISTS categorias (
    id_categoria INT NOT NULL AUTO_INCREMENT,
    nome VARCHAR(50) NOT NULL,
    PRIMARY KEY (id_categoria)
);

CREATE TABLE IF NOT EXISTS usuarios (
    id_usuario INT NOT NULL AUTO_INCREMENT,
    nome VARCHAR(30) NOT NULL,
    email VARCHAR(150) NOT NULL,
    senha VARCHAR(255) NOT NULL,
    cep CHAR(8) NULL,
    estado CHAR(2) NULL,
    cidade VARCHAR(100) NULL,
    rua VARCHAR(150) NULL,
    numero VARCHAR(20) NULL,
    descricao VARCHAR(500) NULL,
    foto_perfil VARCHAR(255) NULL,
    foto_banner VARCHAR(255) NULL,
    tipo ENUM('admin', 'usuario') DEFAULT 'usuario',
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    justificativa_desativacao TEXT NULL,
    PRIMARY KEY (id_usuario),
    UNIQUE KEY email (email)
);

SET @coluna_descricao_perfil = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'descricao'
);
SET @sql_descricao_perfil = IF(
    @coluna_descricao_perfil = 0,
    'ALTER TABLE usuarios ADD COLUMN descricao VARCHAR(500) NULL',
    'SELECT 1'
);
PREPARE stmt_descricao_perfil FROM @sql_descricao_perfil;
EXECUTE stmt_descricao_perfil;
DEALLOCATE PREPARE stmt_descricao_perfil;

SET @coluna_foto_perfil = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'foto_perfil'
);
SET @sql_foto_perfil = IF(
    @coluna_foto_perfil = 0,
    'ALTER TABLE usuarios ADD COLUMN foto_perfil VARCHAR(255) NULL',
    'SELECT 1'
);
PREPARE stmt_foto_perfil FROM @sql_foto_perfil;
EXECUTE stmt_foto_perfil;
DEALLOCATE PREPARE stmt_foto_perfil;

SET @coluna_foto_banner = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'foto_banner'
);
SET @sql_foto_banner = IF(
    @coluna_foto_banner = 0,
    'ALTER TABLE usuarios ADD COLUMN foto_banner VARCHAR(255) NULL',
    'SELECT 1'
);
PREPARE stmt_foto_banner FROM @sql_foto_banner;
EXECUTE stmt_foto_banner;
DEALLOCATE PREPARE stmt_foto_banner;

CREATE TABLE IF NOT EXISTS jogos (
    id_jogo INT NOT NULL AUTO_INCREMENT,
    id_categoria INT NOT NULL,
    nome VARCHAR(100) NOT NULL,
    estoque INT NOT NULL,
    preco DECIMAL(10,2) NOT NULL,
    imagem VARCHAR(255) DEFAULT NULL,
    favorito TINYINT(1) DEFAULT '0',
    slug VARCHAR(100) DEFAULT NULL,
    marca VARCHAR(100) NOT NULL DEFAULT '',
    genero VARCHAR(255) NOT NULL DEFAULT '',
    descricao TEXT DEFAULT NULL,
    plataformas VARCHAR(255) NOT NULL DEFAULT '',
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    destaque TINYINT(1) NOT NULL DEFAULT 0,
    estoque_online INT NOT NULL DEFAULT 25,
    estoque_fisico INT NOT NULL DEFAULT 25,
    preco_online DECIMAL(10,2) DEFAULT NULL,
    preco_fisico DECIMAL(10,2) DEFAULT NULL,
    customizado TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (id_jogo),
    UNIQUE KEY uq_jogos_slug (slug),
    KEY id_categoria (id_categoria),
    CONSTRAINT jogos_ibfk_1 FOREIGN KEY (id_categoria) REFERENCES categorias (id_categoria)
);

CREATE TABLE IF NOT EXISTS pedidos (
    id_pedido INT NOT NULL AUTO_INCREMENT,
    id_usuario INT NOT NULL,
    data_pedido TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    valor_total DECIMAL(10,2) NOT NULL,
    status_pagamento ENUM('aguardando_pagamento', 'pago', 'recusado') NOT NULL DEFAULT 'aguardando_pagamento',
    valor_pix DECIMAL(10,2) NOT NULL DEFAULT 0.01,
    pix_payload TEXT NULL,
    validado_por INT NULL,
    validado_em TIMESTAMP NULL DEFAULT NULL,
    motivo_recusa VARCHAR(500) NULL,
    PRIMARY KEY (id_pedido),
    KEY id_usuario (id_usuario),
    KEY idx_pedidos_status (status_pagamento),
    CONSTRAINT pedidos_ibfk_1 FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario),
    CONSTRAINT fk_pedidos_validado_por FOREIGN KEY (validado_por) REFERENCES usuarios (id_usuario)
);

CREATE TABLE IF NOT EXISTS itens_pedido (
    id_itens_pedido INT NOT NULL AUTO_INCREMENT,
    id_pedido INT NOT NULL,
    id_jogo INT NOT NULL,
    quantidade INT NOT NULL,
    tipo ENUM('digital', 'fisico') NULL,
    condicao VARCHAR(40) NULL,
    plataforma VARCHAR(100) NULL,
    preco_unitario DECIMAL(10,2) NULL,
    PRIMARY KEY (id_itens_pedido),
    KEY id_pedido (id_pedido),
    KEY id_jogo (id_jogo),
    CONSTRAINT itens_pedido_ibfk_1 FOREIGN KEY (id_pedido) REFERENCES pedidos (id_pedido),
    CONSTRAINT itens_pedido_ibfk_2 FOREIGN KEY (id_jogo) REFERENCES jogos (id_jogo)
);

CREATE TABLE IF NOT EXISTS chaves_jogo (
    id_chave BIGINT NOT NULL AUTO_INCREMENT,
    id_jogo INT NOT NULL,
    chave VARCHAR(255) NOT NULL,
    status ENUM('disponivel', 'reservada', 'liberada') NOT NULL DEFAULT 'disponivel',
    id_pedido INT NULL,
    id_item_pedido INT NULL,
    id_usuario INT NULL,
    criada_por INT NULL,
    criada_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reservada_em TIMESTAMP NULL DEFAULT NULL,
    liberada_em TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id_chave),
    UNIQUE KEY uq_chaves_jogo_valor (id_jogo, chave),
    KEY idx_chaves_disponiveis (id_jogo, status),
    KEY idx_chaves_pedido (id_pedido, status),
    KEY idx_chaves_usuario (id_usuario, status),
    CONSTRAINT fk_chaves_jogo_jogo FOREIGN KEY (id_jogo) REFERENCES jogos (id_jogo),
    CONSTRAINT fk_chaves_jogo_pedido FOREIGN KEY (id_pedido) REFERENCES pedidos (id_pedido),
    CONSTRAINT fk_chaves_jogo_item FOREIGN KEY (id_item_pedido) REFERENCES itens_pedido (id_itens_pedido),
    CONSTRAINT fk_chaves_jogo_usuario FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario),
    CONSTRAINT fk_chaves_jogo_criada_por FOREIGN KEY (criada_por) REFERENCES usuarios (id_usuario)
);

CREATE TABLE IF NOT EXISTS notificacoes (
    id_notificacao BIGINT NOT NULL AUTO_INCREMENT,
    id_usuario INT NOT NULL,
    tipo VARCHAR(50) NOT NULL,
    titulo VARCHAR(150) NOT NULL,
    descricao VARCHAR(500) NOT NULL,
    id_pedido INT NULL,
    criada_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    lida_em TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id_notificacao),
    KEY idx_notificacoes_usuario_data (id_usuario, criada_em),
    KEY idx_notificacoes_nao_lidas (id_usuario, lida_em),
    CONSTRAINT fk_notificacoes_usuario FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario),
    CONSTRAINT fk_notificacoes_pedido FOREIGN KEY (id_pedido) REFERENCES pedidos (id_pedido)
);

CREATE TABLE IF NOT EXISTS cupons (
    id_cupom INT NOT NULL AUTO_INCREMENT,
    codigo VARCHAR(32) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL,
    desconto_percentual DECIMAL(5,2) NOT NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    criado_por INT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_cupom),
    UNIQUE KEY uq_cupons_codigo (codigo),
    KEY idx_cupons_ativo (ativo)
);

CREATE TABLE IF NOT EXISTS pedido_status_historico (
    id_historico BIGINT NOT NULL AUTO_INCREMENT,
    id_pedido INT NOT NULL,
    status_anterior VARCHAR(32) NULL,
    status_novo VARCHAR(32) NOT NULL,
    id_admin INT NULL,
    observacao VARCHAR(500) NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_historico),
    KEY idx_historico_pedido_data (id_pedido, criado_em),
    CONSTRAINT fk_historico_pedido FOREIGN KEY (id_pedido) REFERENCES pedidos (id_pedido),
    CONSTRAINT fk_historico_admin FOREIGN KEY (id_admin) REFERENCES usuarios (id_usuario)
);

CREATE TABLE IF NOT EXISTS comentarios (
    id_comentario INT NOT NULL AUTO_INCREMENT,
    id_jogo INT NOT NULL,
    id_usuario INT NOT NULL,
    comentario TEXT NOT NULL,
    nota INT DEFAULT NULL,
    criado_em TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_comentario),
    KEY id_jogo (id_jogo),
    KEY id_usuario (id_usuario),
    CONSTRAINT comentarios_ibfk_1 FOREIGN KEY (id_jogo) REFERENCES jogos (id_jogo),
    CONSTRAINT comentarios_ibfk_2 FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario)
);

CREATE TABLE IF NOT EXISTS movimentacoes_estoque (
    id_movimentacoes_estoque INT NOT NULL AUTO_INCREMENT,
    id_jogo INT NOT NULL,
    id_usuario INT NOT NULL,
    tipo ENUM('entrada', 'saida') NOT NULL,
    quantidade INT NOT NULL,
    PRIMARY KEY (id_movimentacoes_estoque)
);

-- Migração idempotente para bancos criados com versões anteriores deste arquivo.
-- Pedidos antigos usavam confirmação imediata na demonstração, portanto são preservados como pagos.
SET @existe_coluna = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pedidos' AND COLUMN_NAME = 'status_pagamento'
);
SET @sql_migracao = IF(
    @existe_coluna = 0,
    'ALTER TABLE pedidos ADD COLUMN status_pagamento VARCHAR(32) NULL DEFAULT NULL',
    'SELECT 1'
);
PREPARE stmt_migracao FROM @sql_migracao;
EXECUTE stmt_migracao;
DEALLOCATE PREPARE stmt_migracao;

SET @existe_coluna = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pedidos' AND COLUMN_NAME = 'valor_pix'
);
SET @sql_migracao = IF(
    @existe_coluna = 0,
    'ALTER TABLE pedidos ADD COLUMN valor_pix DECIMAL(10,2) NULL DEFAULT NULL',
    'SELECT 1'
);
PREPARE stmt_migracao FROM @sql_migracao;
EXECUTE stmt_migracao;
DEALLOCATE PREPARE stmt_migracao;

SET @existe_coluna = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pedidos' AND COLUMN_NAME = 'pix_payload'
);
SET @sql_migracao = IF(
    @existe_coluna = 0,
    'ALTER TABLE pedidos ADD COLUMN pix_payload TEXT NULL',
    'SELECT 1'
);
PREPARE stmt_migracao FROM @sql_migracao;
EXECUTE stmt_migracao;
DEALLOCATE PREPARE stmt_migracao;

SET @existe_coluna = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pedidos' AND COLUMN_NAME = 'validado_por'
);
SET @sql_migracao = IF(
    @existe_coluna = 0,
    'ALTER TABLE pedidos ADD COLUMN validado_por INT NULL',
    'SELECT 1'
);
PREPARE stmt_migracao FROM @sql_migracao;
EXECUTE stmt_migracao;
DEALLOCATE PREPARE stmt_migracao;

SET @existe_coluna = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pedidos' AND COLUMN_NAME = 'validado_em'
);
SET @sql_migracao = IF(
    @existe_coluna = 0,
    'ALTER TABLE pedidos ADD COLUMN validado_em TIMESTAMP NULL DEFAULT NULL',
    'SELECT 1'
);
PREPARE stmt_migracao FROM @sql_migracao;
EXECUTE stmt_migracao;
DEALLOCATE PREPARE stmt_migracao;

SET @existe_coluna = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pedidos' AND COLUMN_NAME = 'motivo_recusa'
);
SET @sql_migracao = IF(
    @existe_coluna = 0,
    'ALTER TABLE pedidos ADD COLUMN motivo_recusa VARCHAR(500) NULL',
    'SELECT 1'
);
PREPARE stmt_migracao FROM @sql_migracao;
EXECUTE stmt_migracao;
DEALLOCATE PREPARE stmt_migracao;

UPDATE pedidos
SET status_pagamento = 'pago', valor_pix = 0.00
WHERE status_pagamento IS NULL;
ALTER TABLE pedidos
    MODIFY COLUMN status_pagamento ENUM('aguardando_pagamento', 'pago', 'recusado')
        NOT NULL DEFAULT 'aguardando_pagamento',
    MODIFY COLUMN valor_pix DECIMAL(10,2) NOT NULL DEFAULT 0.01;

SET @existe_coluna = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'itens_pedido' AND COLUMN_NAME = 'tipo'
);
SET @sql_migracao = IF(
    @existe_coluna = 0,
    'ALTER TABLE itens_pedido ADD COLUMN tipo ENUM(''digital'', ''fisico'') NULL',
    'SELECT 1'
);
PREPARE stmt_migracao FROM @sql_migracao;
EXECUTE stmt_migracao;
DEALLOCATE PREPARE stmt_migracao;

SET @existe_coluna = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'itens_pedido' AND COLUMN_NAME = 'condicao'
);
SET @sql_migracao = IF(
    @existe_coluna = 0,
    'ALTER TABLE itens_pedido ADD COLUMN condicao VARCHAR(40) NULL',
    'SELECT 1'
);
PREPARE stmt_migracao FROM @sql_migracao;
EXECUTE stmt_migracao;
DEALLOCATE PREPARE stmt_migracao;

SET @existe_coluna = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'itens_pedido' AND COLUMN_NAME = 'plataforma'
);
SET @sql_migracao = IF(
    @existe_coluna = 0,
    'ALTER TABLE itens_pedido ADD COLUMN plataforma VARCHAR(100) NULL',
    'SELECT 1'
);
PREPARE stmt_migracao FROM @sql_migracao;
EXECUTE stmt_migracao;
DEALLOCATE PREPARE stmt_migracao;

SET @existe_coluna = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'itens_pedido' AND COLUMN_NAME = 'preco_unitario'
);
SET @sql_migracao = IF(
    @existe_coluna = 0,
    'ALTER TABLE itens_pedido ADD COLUMN preco_unitario DECIMAL(10,2) NULL',
    'SELECT 1'
);
PREPARE stmt_migracao FROM @sql_migracao;
EXECUTE stmt_migracao;
DEALLOCATE PREPARE stmt_migracao;

SET @existe_indice = (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pedidos' AND INDEX_NAME = 'idx_pedidos_status'
);
SET @sql_migracao = IF(
    @existe_indice = 0,
    'ALTER TABLE pedidos ADD KEY idx_pedidos_status (status_pagamento)',
    'SELECT 1'
);
PREPARE stmt_migracao FROM @sql_migracao;
EXECUTE stmt_migracao;
DEALLOCATE PREPARE stmt_migracao;

SET @existe_fk = (
    SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'pedidos' AND CONSTRAINT_NAME = 'fk_pedidos_validado_por'
);
SET @sql_migracao = IF(
    @existe_fk = 0,
    'ALTER TABLE pedidos ADD CONSTRAINT fk_pedidos_validado_por FOREIGN KEY (validado_por) REFERENCES usuarios (id_usuario)',
    'SELECT 1'
);
PREPARE stmt_migracao FROM @sql_migracao;
EXECUTE stmt_migracao;
DEALLOCATE PREPARE stmt_migracao;

-- Migração idempotente das extensões relacionadas a keys reservadas e notificações.
SET @existe_coluna = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'chaves_jogo' AND COLUMN_NAME = 'id_pedido'
);
SET @sql_migracao = IF(
    @existe_coluna = 0,
    'ALTER TABLE chaves_jogo ADD COLUMN id_pedido INT NULL',
    'SELECT 1'
);
PREPARE stmt_migracao FROM @sql_migracao;
EXECUTE stmt_migracao;
DEALLOCATE PREPARE stmt_migracao;

SET @existe_coluna = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'chaves_jogo' AND COLUMN_NAME = 'id_item_pedido'
);
SET @sql_migracao = IF(
    @existe_coluna = 0,
    'ALTER TABLE chaves_jogo ADD COLUMN id_item_pedido INT NULL',
    'SELECT 1'
);
PREPARE stmt_migracao FROM @sql_migracao;
EXECUTE stmt_migracao;
DEALLOCATE PREPARE stmt_migracao;

SET @existe_coluna = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'chaves_jogo' AND COLUMN_NAME = 'id_usuario'
);
SET @sql_migracao = IF(
    @existe_coluna = 0,
    'ALTER TABLE chaves_jogo ADD COLUMN id_usuario INT NULL',
    'SELECT 1'
);
PREPARE stmt_migracao FROM @sql_migracao;
EXECUTE stmt_migracao;
DEALLOCATE PREPARE stmt_migracao;

SET @existe_coluna = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'chaves_jogo' AND COLUMN_NAME = 'reservada_em'
);
SET @sql_migracao = IF(
    @existe_coluna = 0,
    'ALTER TABLE chaves_jogo ADD COLUMN reservada_em TIMESTAMP NULL DEFAULT NULL',
    'SELECT 1'
);
PREPARE stmt_migracao FROM @sql_migracao;
EXECUTE stmt_migracao;
DEALLOCATE PREPARE stmt_migracao;

SET @existe_coluna = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'chaves_jogo' AND COLUMN_NAME = 'liberada_em'
);
SET @sql_migracao = IF(
    @existe_coluna = 0,
    'ALTER TABLE chaves_jogo ADD COLUMN liberada_em TIMESTAMP NULL DEFAULT NULL',
    'SELECT 1'
);
PREPARE stmt_migracao FROM @sql_migracao;
EXECUTE stmt_migracao;
DEALLOCATE PREPARE stmt_migracao;

SET @existe_coluna = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notificacoes' AND COLUMN_NAME = 'id_pedido'
);
SET @sql_migracao = IF(
    @existe_coluna = 0,
    'ALTER TABLE notificacoes ADD COLUMN id_pedido INT NULL',
    'SELECT 1'
);
PREPARE stmt_migracao FROM @sql_migracao;
EXECUTE stmt_migracao;
DEALLOCATE PREPARE stmt_migracao;

SET @existe_coluna = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notificacoes' AND COLUMN_NAME = 'lida_em'
);
SET @sql_migracao = IF(
    @existe_coluna = 0,
    'ALTER TABLE notificacoes ADD COLUMN lida_em TIMESTAMP NULL DEFAULT NULL',
    'SELECT 1'
);
PREPARE stmt_migracao FROM @sql_migracao;
EXECUTE stmt_migracao;
DEALLOCATE PREPARE stmt_migracao;
