-- Vínculo canteiro x canteirista só em canteiros_e_usuarios.
--   * Ele é gravado apenas pela edição do canteiro (Gestão de Canteiros) e pela inativação do canteirista.
--   * canteiristas_canteiros (cópia antiga do vínculo) deixa de existir: o que ainda estiver só nela
--     é copiado para canteiros_e_usuarios antes de remover a tabela.
--   * A API genérica /canteiros-e-usuarios foi removida; as permissões dela saem dos cargos.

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

DROP TABLE canteiristas_canteiros;

DELETE pe FROM permissoes_de_excecao pe
JOIN permissoes p ON p.uuid = pe.permissao_uuid
WHERE p.slug LIKE 'canteiros\_e\_usuarios\_%';

DELETE pc FROM permissoes_de_cargo pc
JOIN permissoes p ON p.uuid = pc.permissao_uuid
WHERE p.slug LIKE 'canteiros\_e\_usuarios\_%';

UPDATE permissoes SET excluido = 1 WHERE slug LIKE 'canteiros\_e\_usuarios\_%';
