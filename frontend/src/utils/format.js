export const formatarCpf = (cpf) => {
    if (!cpf) return '-'
    const s = cpf.replace(/\D/g, '')
    if (s.length !== 11) return cpf
    return s.replace(/(\d{3})(\d{3})(\d{3})(\d{2})/, '$1.$2.$3-$4')
}

export const cpfEstaMascarado = (cpf) => String(cpf ?? '').includes('*')

// Nas listagens o CPF vem mascarado (***.456.789-**): a busca compara só os dígitos visíveis
export const cpfCorresponde = (cpf, termo) => {
    const texto = String(termo ?? '').trim()
    if (!/^[\d.\-\s]+$/.test(texto)) return false
    const busca = texto.replace(/\D/g, '')
    const digitos = String(cpf ?? '').replace(/\D/g, '')
    if (!busca || !digitos) return false
    if (cpfEstaMascarado(cpf) && busca.length === 11) return busca.slice(3, 9) === digitos
    return digitos.includes(busca)
}

// Valor em centavos (como a API guarda) para "R$ 1.234,56"
export const formatarCentavos = centavos =>
  (Number(centavos || 0) / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })

// Data "AAAA-MM-DD" para "DD/MM/AAAA" sem new Date(), para não deslocar o dia pelo fuso
export const formatarDataISO = data => {
  if (!data) return '—'
  const [ano, mes, dia] = String(data).substring(0, 10).split('-')
  return `${dia}/${mes}/${ano}`
}

// Lista de objetos para { uuid: objeto }. Aceita itens com "uuid" ou só "id".
export const indexarPorUuid = lista =>
  Object.fromEntries((lista || []).map(item => [item.uuid || item.id, item]))

// A API às vezes devolve a lista direto e às vezes dentro de "data"
export const listaDaResposta = resposta => {
  const corpo = resposta?.data
  return Array.isArray(corpo) ? corpo : Array.isArray(corpo?.data) ? corpo.data : []
}
