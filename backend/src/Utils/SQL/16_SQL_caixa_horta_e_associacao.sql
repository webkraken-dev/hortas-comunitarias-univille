-- Caixa (entradas e saídas) isolado por escopo:
--   * caixa da HORTA (financeiro_da_horta): o admin da horta lança; os canteiristas da horta
--     consultam (gestão à vista); a associação consulta as hortas dela, sem editar.
--   * caixa da ASSOCIAÇÃO (financeiro_da_associacao): só a associação vê e lança.
--     A horta e os canteiristas não enxergam o caixa da associação.
-- tipo: 1 = entrada (receita), 2 = saída (despesa).
-- pagamento_uuid: entrada gerada automaticamente ao registrar o pagamento de uma mensalidade.

ALTER TABLE financeiro_da_horta
    ADD COLUMN tipo TINYINT NULL AFTER uuid,
    ADD COLUMN pagamento_uuid CHAR(36) NULL AFTER horta_uuid,
    ADD INDEX idx_financeiro_da_horta_horta_data (horta_uuid, data_do_lancamento),
    ADD INDEX idx_financeiro_da_horta_pagamento (pagamento_uuid);

ALTER TABLE financeiro_da_associacao
    ADD COLUMN tipo TINYINT NULL AFTER uuid,
    ADD INDEX idx_financeiro_da_associacao_assoc_data (associacao_uuid, data_do_lancamento);

-- Lançamentos antigos: o tipo vem da categoria (1 = receita); sem categoria de receita, é saída
UPDATE financeiro_da_horta f
LEFT JOIN categorias_financeiras c ON c.uuid = f.categoria_uuid
SET f.tipo = IF(c.tipo = 1, 1, 2)
WHERE f.tipo IS NULL;

UPDATE financeiro_da_associacao f
LEFT JOIN categorias_financeiras c ON c.uuid = f.categoria_uuid
SET f.tipo = IF(c.tipo = 1 OR f.mensalidade_uuid IS NOT NULL, 1, 2)
WHERE f.tipo IS NULL;

ALTER TABLE financeiro_da_horta MODIFY tipo TINYINT NOT NULL;
ALTER TABLE financeiro_da_associacao MODIFY tipo TINYINT NOT NULL;

-- ================= PERMISSÕES =================
-- Canteirista: consulta o caixa da própria horta (o Service limita à horta do usuário)
INSERT INTO permissoes_de_cargo (uuid, cargo_uuid, permissao_uuid, excluido, usuario_criador_uuid, data_de_criacao)
SELECT UUID(), c.uuid, p.uuid, 0, NULL, NOW()
FROM cargos c CROSS JOIN permissoes p
WHERE c.slug = 'canteirista'
AND p.slug IN ('financeiro_da_horta_get', 'financeiro_da_horta_get_uuid', 'financeiro_da_horta_get_horta')
AND NOT EXISTS (
    SELECT 1 FROM permissoes_de_cargo pc
    WHERE pc.cargo_uuid = c.uuid AND pc.permissao_uuid = p.uuid AND pc.excluido = 0
);

-- Admin da horta: deixa de ver o caixa da associação
DELETE pc FROM permissoes_de_cargo pc
JOIN cargos c ON c.uuid = pc.cargo_uuid
JOIN permissoes p ON p.uuid = pc.permissao_uuid
WHERE c.slug = 'admin_horta_geral'
AND p.slug LIKE 'financeiro\_da\_associacao\_%';

-- Admin da associação: só consulta o caixa das hortas
DELETE pc FROM permissoes_de_cargo pc
JOIN cargos c ON c.uuid = pc.cargo_uuid
JOIN permissoes p ON p.uuid = pc.permissao_uuid
WHERE c.slug = 'admin_associacao_geral'
AND p.slug IN ('financeiro_da_horta_post', 'financeiro_da_horta_put', 'financeiro_da_horta_delete');
