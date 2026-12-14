-- Pagamento é sempre de uma mensalidade: não existe mais pagamento avulso.
-- Qualquer outro recebimento ou gasto é lançado como entrada ou saída no caixa
-- (financeiro_da_horta / financeiro_da_associacao).
--   * desativa (exclusão lógica) os pagamentos avulsos que já existiam;
--   * remove a permissão de editar pagamento (a rota PUT /pagamentos/{id} deixou de existir).
--     pagamentos_post continua: é a permissão de POST /pagamentos/mensalidade.

UPDATE pagamentos
SET excluido = 1,
    observacao = TRIM(CONCAT(COALESCE(observacao, ''), ' [removido: pagamento avulso descontinuado]'))
WHERE mensalidade_uuid IS NULL AND excluido = 0;

DELETE pc FROM permissoes_de_cargo pc
JOIN permissoes p ON p.uuid = pc.permissao_uuid
WHERE p.slug = 'pagamentos_put';
