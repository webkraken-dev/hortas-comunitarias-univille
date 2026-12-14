-- Regra de negócio: quem define e cobra a mensalidade do canteirista é a HORTA, não a associação.
-- A horta repassa à associação o percentual definido em hortas.percentual_taxa_associado.
--   * admin_horta_geral passa a ler, criar, editar e excluir mensalidades_da_associacao
--     (o MensalidadeDaAssociacaoService limita aos canteiristas da própria horta);
--   * admin_associacao_geral fica só com a consulta (acompanha as hortas da associação).

INSERT INTO permissoes_de_cargo (uuid, cargo_uuid, permissao_uuid, excluido, usuario_criador_uuid, data_de_criacao)
SELECT UUID(), c.uuid, p.uuid, 0, NULL, NOW()
FROM cargos c CROSS JOIN permissoes p
WHERE c.slug = 'admin_horta_geral'
AND p.slug IN (
    'mensalidades_da_associacao_get', 'mensalidades_da_associacao_get_uuid', 'mensalidades_da_associacao_get_usuario',
    'mensalidades_da_associacao_post', 'mensalidades_da_associacao_put', 'mensalidades_da_associacao_delete'
)
AND NOT EXISTS (
    SELECT 1 FROM permissoes_de_cargo pc
    WHERE pc.cargo_uuid = c.uuid AND pc.permissao_uuid = p.uuid AND pc.excluido = 0
);

DELETE pc FROM permissoes_de_cargo pc
JOIN cargos c ON c.uuid = pc.cargo_uuid
JOIN permissoes p ON p.uuid = pc.permissao_uuid
WHERE c.slug = 'admin_associacao_geral'
AND p.slug IN ('mensalidades_da_associacao_post', 'mensalidades_da_associacao_put', 'mensalidades_da_associacao_delete');
