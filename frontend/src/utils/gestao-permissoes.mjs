export function estadoInicial() {
  return { catalogo: [], cargo: [], efetivas: [], excecoes: [], carregando: false, salvando: null, pronto: false, erro: '', aviso: '' }
}

export function listarPermissoes(estado) {
  const herdadas = new Set(estado.cargo.map(item => item.permissao_uuid))
  const efetivas = new Set(estado.efetivas.map(item => item.uuid))
  const excecoes = new Map(estado.excecoes.map(item => [item.permissao_uuid, item]))
  return estado.catalogo.map(item => ({
    ...item, herdada: herdadas.has(item.uuid), efetiva: efetivas.has(item.uuid), excecao: excecoes.get(item.uuid)
  }))
}

const mensagemErro = erro => erro.response?.data?.detail || erro.response?.data?.error || erro.message || 'Não foi possível concluir a operação.'
function lista(resposta) {
  if (!Array.isArray(resposta.data)) throw new Error('Formato de permissões inválido na resposta da API.')
  return resposta.data
}

// Estado fornecido pelo componente (reactive), sem dependência de Vue para testar as operações.
export function criarGestaoPermissoes(service, estado) {
  let versao = 0
  let usuarioUuid

  async function carregar(uuid, cargoUuid) {
    const atual = ++versao
    usuarioUuid = uuid
    Object.assign(estado, estadoInicial(), { carregando: true })
    try {
      const [cargo, efetivas, catalogo, excecoes] = await Promise.all([
        cargoUuid ? service.getDoCargo(cargoUuid) : Promise.resolve({ data: [] }),
        service.getDoUsuario(uuid), service.getCatalogo(), service.getExcecoes()
      ])
      if (atual !== versao) return
      Object.assign(estado, {
        cargo: lista(cargo), efetivas: lista(efetivas), catalogo: lista(catalogo),
        excecoes: lista(excecoes).filter(item => item.usuario_uuid === uuid && !Number(item.excluido)),
        pronto: true
      })
    } catch (erro) {
      if (atual === versao) estado.erro = mensagemErro(erro)
    } finally {
      if (atual === versao) estado.carregando = false
    }
  }

  async function gravar(permissaoUuid, restaurar, liberado) {
    if (!estado.pronto || estado.salvando !== null || estado.carregando) return
    const atual = versao
    const uuid = usuarioUuid
    estado.salvando = permissaoUuid
    estado.erro = ''
    estado.aviso = ''
    let gravou = false
    try {
      if (restaurar) {
        const excecao = estado.excecoes.find(item => item.permissao_uuid === permissaoUuid)
        if (!excecao) return
        await service.removerExcecao(excecao.uuid)
        if (atual !== versao) return
        estado.excecoes = estado.excecoes.filter(item => item.uuid !== excecao.uuid)
      } else {
        const resposta = await service.criarExcecao({ usuario_uuid: uuid, permissao_uuid: permissaoUuid, liberado: liberado ? 1 : 0 })
        if (atual !== versao) return
        estado.excecoes = [...estado.excecoes.filter(item => item.permissao_uuid !== permissaoUuid), resposta.data]
      }
      gravou = true
      // A API continua sendo a fonte do acesso efetivo; não recarrega a página.
      const efetivas = lista(await service.getDoUsuario(uuid))
      if (atual === versao) {
        estado.efetivas = efetivas
        estado.aviso = restaurar ? 'Padrão do cargo restaurado.' : 'Exceção salva.'
      }
    } catch (erro) {
      if (atual === versao) {
        estado.erro = gravou
          ? 'Alteração salva, mas não foi possível atualizar as permissões efetivas. Clique em Recarregar permissões.'
          : mensagemErro(erro)
        // Após falha de rede o resultado pode ser ambíguo: exigir uma leitura antes de tentar gravar outra vez.
        if (gravou || !erro.response) estado.pronto = false
      }
    } finally {
      if (atual === versao) estado.salvando = null
    }
  }

  return {
    carregar,
    alterar: (uuid, liberado) => gravar(uuid, false, liberado),
    restaurar: uuid => gravar(uuid, true),
    invalidar: () => { versao++ }
  }
}
