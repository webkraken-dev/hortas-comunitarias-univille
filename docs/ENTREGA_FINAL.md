# Entrega final — Hortas Comunitárias Univille

Estado analisado: `main` em `c9b93a7` (04/12/2026), mais as 11 branches remotas.

---

## Parte 1 — O que corrigir na especificação da API (Redoc)

### 1.1 Por que o Redoc publicado está desatualizado

| Problema | Onde | Correção |
| --- | --- | --- |
| O `docs/index.html` publicado é do **Initial commit (18/09/2026)** e nunca foi regenerado | `docs/index.html` | Rodar o workflow depois das correções abaixo |
| O workflow só dispara na branch `feat-collection-org`, que **não existe** | `.github/workflows/api-doc.yml` | Trocar `branches: [feat-collection-org]` por `branches: [main]` |
| `servers` sai como `undefined://{{BASE_URL}}` (o Redoc não consegue montar a URL) | conversão `postman-to-openapi` | Passar `servers` nas opções (exemplo abaixo) |
| Nenhum esquema de autenticação: o Redoc não mostra que as rotas exigem `Authorization: Bearer <JWT>` | coleção Postman sem `auth` | Pôr `auth` do tipo bearer no nível da coleção (`{{JWT_ADM_PLT}}`) e `noauth` em `sessoes/login` e `sessoes/cadastro` |
| Badges e link do Redoc no README apontam para o fork da turma anterior (`lvcaspacifico`) | `README.md` | Apontar para `wellingtongr3in.github.io/hortas-comunitarias-univille` (conferir se o Pages está ligado em *Settings → Pages*, pasta `/docs` da `main`) |

Ajuste no passo de conversão do `api-doc.yml`:

```js
postmanToOpenApi('postman/hortas-comunitarias.postman_collection.json', 'openapi.yaml', {
  info: { title: 'Hortas Comunitárias Univille — API', version: '2.0.0' },
  servers: [
    { url: 'http://localhost:8181/api', description: 'Local (Docker)' },
    { url: 'https://hortas-comunitarias-univille-production.up.railway.app/api', description: 'Produção' }
  ]
})
```

**Observação sobre os números:** a coleção que gera o Redoc (`hortas-comunitarias`) tem **108 requests**. As **117** são da `smoke-tests`, que é só para CI. O backend expõe **152 rotas**, então faltam **44** na documentação.

### 1.2 Endpoints que faltam na coleção/Redoc (44)

**Novos desta turma (14):**

| Módulo | Método e rota |
| --- | --- |
| Itens do inventário | `GET /v1/itens-do-inventario` |
| | `GET /v1/itens-do-inventario/{uuid}` |
| | `GET /v1/itens-do-inventario/associacao/{uuid}` |
| | `GET /v1/itens-do-inventario/horta/{uuid}` |
| | `POST /v1/itens-do-inventario` |
| | `PUT /v1/itens-do-inventario/{uuid}` |
| | `DELETE /v1/itens-do-inventario/{uuid}` |
| Movimentações do inventário | `GET /v1/movimentacoes-do-inventario` |
| | `GET /v1/movimentacoes-do-inventario/{uuid}` |
| | `GET /v1/movimentacoes-do-inventario/item/{uuid}` |
| | `POST /v1/movimentacoes-do-inventario` |
| Pagamentos | `POST /v1/pagamentos/mensalidade` |
| Notificações | `POST /v1/notificacoes/marcar-todas-lidas` |
| | `POST /v1/notificacoes/{id}/marcar-lida` |

**Já existiam no backend, mas nunca entraram na coleção (30):**

| Módulo | Rotas |
| --- | --- |
| Canteiristas (pasta inteira, 9) | `GET /canteiristas`, `GET /canteiristas/filtro`, `GET /canteiristas/estatisticas`, `GET /canteiristas/{uuid}`, `POST /canteiristas`, `PUT /canteiristas/{uuid}`, `PATCH /canteiristas/{uuid}/ativar`, `PATCH /canteiristas/{uuid}/desativar`, `DELETE /canteiristas/{uuid}` |
| Dependentes (pasta inteira, 5) | `GET`, `GET /{uuid}`, `POST`, `PUT /{uuid}`, `DELETE /{uuid}` |
| Notificações (restante, 6) | `GET /notificacoes`, `GET /notificacoes/ativas`, `GET /notificacoes/{id}`, `POST /notificacoes`, `PUT /notificacoes/{id}`, `DELETE /notificacoes/{id}` |
| Pagamentos (restante, 5) | `GET /pagamentos`, `GET /pagamentos/{id}`, `POST /pagamentos`, `PUT /pagamentos/{id}`, `DELETE /pagamentos/{id}` |
| Canteiros (3) | `GET /canteiros/search`, `GET /canteiros/summary/admin`, `GET /canteiros/summary/meus-canteiros` |
| Fila de usuários (1) | `POST /fila-de-usuarios` |
| Planos (1) | `POST /planos` |

### 1.3 Contrato do Inventário (para escrever nas descrições e exemplos)

**Item** — `POST /v1/itens-do-inventario`

| Campo | Regra |
| --- | --- |
| `nome` | obrigatório, 1 a 100 caracteres |
| `tipo` | obrigatório: `insumo` ou `ferramenta` |
| `unidade_de_medida` | obrigatório, 1 a 20 caracteres |
| `descricao` | opcional |
| `quantidade` | opcional, ≥ 0. Se > 0, gera automaticamente uma movimentação de entrada "Saldo inicial" |
| `quantidade_minima` | opcional, ≥ 0 |
| `associacao_uuid` **ou** `horta_uuid` | exatamente um dos dois (nunca os dois, nunca nenhum) |

- `PUT`: edita só `nome`, `descricao`, `tipo`, `unidade_de_medida` e `quantidade_minima`. Mandar `quantidade`, `associacao_uuid` ou `horta_uuid` retorna **422**.
- `DELETE`: exclusão lógica (`excluido = 1`).

**Movimentação** — `POST /v1/movimentacoes-do-inventario`

| Campo | Regra |
| --- | --- |
| `item_uuid` | obrigatório |
| `tipo` | `entrada` (soma), `saida` (subtrai; 422 se for maior que o saldo) ou `ajuste` (o valor vira o novo saldo, contagem física) |
| `quantidade` | > 0 para entrada e saída; ≥ 0 para ajuste |
| `observacao` | opcional |

- Resposta traz `quantidade_anterior` e `quantidade_posterior`.
- **Não existe PUT nem DELETE**: erro se corrige com um novo `ajuste`. Vale deixar isso escrito no Redoc.

**Quem acessa:**

| Perfil | Escopo |
| --- | --- |
| Admin da plataforma | Tudo |
| Admin da associação | Itens da própria associação e das hortas dela |
| Admin da horta | Itens da própria horta; sem `GET /itens-do-inventario/associacao/{uuid}` |
| Canteirista | 403 |

**Status:** 200 (leitura/edição/exclusão), 201 (criação), 403 (fora do escopo), 422 (validação).

### 1.4 Mudanças de contrato em rotas que já estavam documentadas

| O que mudou | Impacto na doc |
| --- | --- |
| **Formato de erro padronizado** (`FormatadorDeErrosMiddleware`): `{ "error", "status" }`; validação vem com `details`; erro 500 não expõe mais a mensagem interna e traz `erro_id` | Documentar uma resposta de erro comum: 401, 403, 404, 409, 422 e 500 |
| Erros de regra (`InvalidArgumentException`) passaram de 500 para **422** | Atualizar exemplos de erro |
| **Permissões por perfil** (`RoutePermissionMap` + `RoutePermissionMiddleware`): rota sem permissão responde `403 { "error": "Acesso negado" }` | Pôr em cada rota a permissão exigida (ex.: `itens_do_inventario_post`) |
| **Dados sensíveis** (`PoliticaDeDadosSensiveis`) em usuários, canteiristas, dependentes e canteiros: em listagens o CPF vem mascarado (`***.456.789-**`) e a data de nascimento não vem; admin da plataforma sempre vê CPF mascarado | Descrever o que cada perfil recebe nas listagens e no detalhe |
| Associações ganharam `descricao`, `telefone_de_contato`, `email`, `endereco_texto` | Atualizar corpo de POST/PUT e exemplos |
| Hortas ganharam `telefone_de_contato`, `nome_do_responsavel` | Idem |
| Pagamentos ganharam `mensalidade_uuid` e `mensalidade_tipo` (`associacao`/`plataforma`); `carteirista_uuid` agora aceita `null` | Idem |
| `POST /pagamentos/mensalidade` recebe `mensalidade_tipo`, `mensalidade_uuid`, `valor`, `forma_pagamento`, `data_pagamento` (opcional) e `observacao` (opcional); quita a mensalidade na mesma transação. Mensalidade já paga ou cancelada → 422 | Nova rota |
| `DELETE /pagamentos/{id}` virou **estorno**: exclusão lógica e a mensalidade volta para "em aberto" | Reescrever a descrição |
| Notificações agora têm `lida` por usuário (tabela `notificacoes_lidas`) | Incluir `lida` no exemplo de resposta |
| Rota `/Canteiristas` virou `/canteiristas` (minúsculo) | Usar o caminho novo |

### 1.5 Problemas encontrados que afetam a documentação

1. **"Não encontrado" responde 500, não 404.** 20 services (inclusive os dois do Inventário) lançam `new Exception('... não encontrado')`, que cai no ramo genérico do middleware. O certo é trocar por `RecursoNaoEncontradoException`. Até lá, a doc deveria avisar disso.
2. A descrição de `POST /usuarios` no Redoc fala de "vínculos entre usuário e canteiro": foi copiada de `canteiros-e-usuarios`.
3. O `RoutePermissionMap` tem `GET /mensalidades-da-plataforma/associacao/{uuid}`, mas essa rota não existe.
4. Duas migrations com o número 11 (`11_SQL_inventario.sql` e `11_SQL_pagamentos_mensalidade.sql`).
5. Nenhuma das três coleções testa Inventário, `pagamentos/mensalidade` ou `marcar-lida`.

---

## Parte 2 — O que foi feito no projeto

O semestre começou a partir do fork da turma anterior (Initial commit de 18/09/2026), que já tinha a API REST, o banco de dados, o front-end web e o app mobile em versão MVP. Esta parte resume como o sistema está hoje e o que foi entregue desde então.

### 2.1 Como o sistema está hoje

| Parte | O que existe |
| --- | --- |
| **Backend (API REST)** | PHP 8.2 + Slim 4 + MySQL 8. 152 rotas em 27 módulos: sessões, usuários, associações, hortas, endereços, canteiros, canteiristas, dependentes, cargos e permissões, planos, mensalidades, pagamentos, financeiro, notificações, chaves, fila de usuários e inventário. Autenticação por JWT, permissão checada em cada rota e respostas de erro padronizadas |
| **Front-end web** | Vue 3. Telas de login e cadastro, painel inicial, associações, hortas, canteiros, canteiristas, dependentes, usuários, planos, mensalidades (da plataforma e da associação), pagamentos, notificações, inventário e perfil. Layout com menu lateral e tema escuro; menus e ações aparecem conforme a permissão do perfil |
| **App mobile** | React Native + Expo. Login e cadastro, início, associações, hortas, canteiros, pagamentos e perfil |
| **Infraestrutura** | Docker Compose do sistema completo (MySQL, Redis, PHP, Nginx e front), migrations automáticas e CI no GitHub Actions que sobe a API e roda os testes do Postman (smoke tests e permissões por perfil) em todo PR |
| **Documentação** | Índice geral (`DOCUMENTACAO.md`), Manual do Usuário, documentação da API e do banco, especificação funcional, documentos antigos separados em `docs/legado/` e Redoc (ainda desatualizado, ver Parte 1) |

### 2.2 Entregas do semestre

| Data | Onde | O que foi entregue | Quem |
| --- | --- | --- | --- |
| 14/10 | PR #1 | Correção de bugs de permissão de visualização e de nomes; mensalidades e notificações | xltgui |
| 15/10 | Direto na `main` | Módulo de Inventário: itens, movimentações com histórico de saldo e telas de lista e detalhe | Wellington Grein |
| 15/10 | PR #3 | Atualização da documentação | Pedro Henrique Placidina |
| 15/10 | PR #4 | Marcar notificação como lida | Fellipe Negherbon Prim |
| 16/10 | PR #5 | Tela de gestão de usuários com busca, filtros e resumo de status | Gian Fiamoncini |
| 16/10 | Direto na `main` | Docker do sistema completo; correção da associação nas mensalidades; inventário liberado para o admin de horta; canteirista criado já com horta e associação; pagamentos restritos por cargo | Wellington Grein |
| 22/10 | PR #7 | Permissões por perfil conforme o Manual do Usuário, com testes automáticos de permissão na CI | Wellington Grein |
| 22/10 | Direto na `main` | Credenciais removidas do repositório (a senha do banco na CI passou a ser gerada na hora) | Wellington Grein |
| 03/11 | PR #8 | Tratamento padronizado de erros da API; pagamento vinculado à mensalidade (HC-71); tela de cadastro (HC-54) | xltgui |
| 06/11 | PR #9 | Menor privilégio nos dados sensíveis: CPF mascarado e dados pessoais só para quem pode vê-los | Lucas-Bobato |
| 30/11 | PR #10 | Ajuste das permissões por perfil conforme o Manual do Usuário | Wellington Grein |
| 03/12 | PR #11 | Layout do protótipo no front: menu lateral, painel inicial e tema escuro | Pedro Henrique Placidina |
| 04/12 | PR #12 | Gestão de permissões individuais no modal de usuários (HC-3) | Gian Fiamoncini |
| 04/12 | PR #13 | Admin de horta sem acesso a Associações e Hortas; ações do front só para quem tem permissão | Lucas Felipe |
| 04/12 | `pedro-branch` (PR a abrir) | Especificação funcional (Inventário e Portal do Canteirista), Manual do Usuário atualizado, remoção dos documentos duplicados da raiz e este documento de entrega | Pedro Henrique Placidina |
