-- Adiciona campos de contato e responsáveis (administrador / tesoureiro) na tabela hortas
-- Execute após 00, 01 e 02 (execute uma única vez)

USE railway;

SET FOREIGN_KEY_CHECKS = 0;

SET @col_tel = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'hortas' AND COLUMN_NAME = 'telefone_de_contato'
);
SET @sql_tel = IF(
    @col_tel = 0,
    'ALTER TABLE hortas ADD COLUMN telefone_de_contato VARCHAR(20) NULL AFTER tipo_de_liberacao',
    'SELECT 1'
);
PREPARE stmt_tel FROM @sql_tel;
EXECUTE stmt_tel;
DEALLOCATE PREPARE stmt_tel;

SET @col_admin = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'hortas' AND COLUMN_NAME = 'administrador_uuid'
);
SET @sql_admin_col = IF(
    @col_admin = 0,
    'ALTER TABLE hortas ADD COLUMN administrador_uuid CHAR(36) NULL AFTER telefone_de_contato',
    'SELECT 1'
);
PREPARE stmt_admin_col FROM @sql_admin_col;
EXECUTE stmt_admin_col;
DEALLOCATE PREPARE stmt_admin_col;

SET @col_tes = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'hortas' AND COLUMN_NAME = 'tesoureiro_uuid'
);
SET @sql_tes_col = IF(
    @col_tes = 0,
    'ALTER TABLE hortas ADD COLUMN tesoureiro_uuid CHAR(36) NULL AFTER administrador_uuid',
    'SELECT 1'
);
PREPARE stmt_tes_col FROM @sql_tes_col;
EXECUTE stmt_tes_col;
DEALLOCATE PREPARE stmt_tes_col;

SET @fk_admin_exists = (
    SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND TABLE_NAME = 'hortas'
      AND CONSTRAINT_NAME = 'fk_hortas_administrador'
);

SET @sql_admin = IF(
    @fk_admin_exists = 0,
    'ALTER TABLE hortas ADD CONSTRAINT fk_hortas_administrador FOREIGN KEY (administrador_uuid) REFERENCES usuarios(uuid)',
    'SELECT 1'
);
PREPARE stmt_admin FROM @sql_admin;
EXECUTE stmt_admin;
DEALLOCATE PREPARE stmt_admin;

SET @fk_tes_exists = (
    SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND TABLE_NAME = 'hortas'
      AND CONSTRAINT_NAME = 'fk_hortas_tesoureiro'
);

SET @sql_tes = IF(
    @fk_tes_exists = 0,
    'ALTER TABLE hortas ADD CONSTRAINT fk_hortas_tesoureiro FOREIGN KEY (tesoureiro_uuid) REFERENCES usuarios(uuid)',
    'SELECT 1'
);
PREPARE stmt_tes FROM @sql_tes;
EXECUTE stmt_tes;
DEALLOCATE PREPARE stmt_tes;

SET FOREIGN_KEY_CHECKS = 1;

SET @col_status = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'hortas'
      AND COLUMN_NAME = 'status_da_horta'
);

SET @sql_status = IF(
    @col_status = 0,
    "ALTER TABLE hortas ADD COLUMN status_da_horta VARCHAR(20) NOT NULL DEFAULT 'ativo' AFTER tipo_de_liberacao",
    'SELECT 1'
);
PREPARE stmt_status FROM @sql_status;
EXECUTE stmt_status;
DEALLOCATE PREPARE stmt_status;
