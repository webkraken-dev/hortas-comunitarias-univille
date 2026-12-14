-- Canteirista e atribuição de canteiro
--   * Usuários com cargo de canteirista criados pela Gestão de Usuários não tinham o cadastro em
--     canteiristas e por isso não apareciam na tela "Canteiristas". Cria o cadastro que falta.
--   * A atribuição de canteiro passa a ser feita só na edição do canteiro e o vínculo vigente fica em
--     canteiros_e_usuarios (data_inicio = dia em que o canteirista assumiu). Vínculos que só existiam
--     em canteiristas_canteiros ganham o registro correspondente, com a data em que foram criados.
--   * Canteiro com canteirista fica "Ocupado".

INSERT INTO canteiristas (uuid, horta_uuid, usuario_uuid, telefone, ativo, excluido, usuario_criador_uuid, usuario_alterador_uuid)
SELECT UUID(), u.horta_uuid, u.uuid, NULL,
       CASE WHEN u.status_de_acesso IN ('inativo', 'bloqueado', '0') THEN 0 ELSE 1 END,
       0, u.usuario_criador_uuid, u.usuario_criador_uuid
FROM usuarios u
JOIN cargos c ON c.uuid = u.cargo_uuid AND c.slug = 'canteirista'
WHERE u.excluido = 0
  AND u.horta_uuid IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM canteiristas ct WHERE ct.usuario_uuid = u.uuid AND ct.excluido = 0);

INSERT INTO canteiros_e_usuarios (uuid, canteiro_uuid, usuario_uuid, tipo_vinculo, data_inicio, percentual_responsabilidade, ativo, excluido, usuario_criador_uuid, usuario_alterador_uuid)
SELECT UUID(), cc.canteiro_uuid, ct.usuario_uuid, 1, DATE(cc.data_de_criacao), 100.00, 1, 0, cc.usuario_criador_uuid, cc.usuario_criador_uuid
FROM canteiristas_canteiros cc
JOIN canteiristas ct ON ct.uuid = cc.canteirista_uuid AND ct.excluido = 0 AND ct.usuario_uuid IS NOT NULL
WHERE cc.ativo = 1 AND cc.excluido = 0
  AND NOT EXISTS (
      SELECT 1 FROM canteiros_e_usuarios cu
      WHERE cu.canteiro_uuid = cc.canteiro_uuid AND cu.ativo = 1 AND cu.excluido = 0
  )
  AND NOT EXISTS (
      SELECT 1 FROM canteiros_e_usuarios cu
      WHERE cu.canteiro_uuid = cc.canteiro_uuid AND cu.usuario_uuid = ct.usuario_uuid AND cu.data_inicio = DATE(cc.data_de_criacao)
  );

UPDATE canteiros c
SET c.status = 'Ocupado'
WHERE c.excluido = 0
  AND EXISTS (SELECT 1 FROM canteiros_e_usuarios cu WHERE cu.canteiro_uuid = c.uuid AND cu.ativo = 1 AND cu.excluido = 0);
