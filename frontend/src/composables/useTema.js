import { ref } from 'vue'

// Tema do site: 'claro', 'escuro' ou 'automatico' (segue o sistema operacional).
// A escolha fica salva no navegador. O Bootstrap 5.3 troca as cores pelo atributo data-bs-theme.
const CHAVE = 'hortas-tema'
const tema = ref(lerTemaSalvo())
const midiaEscura = typeof window !== 'undefined' && window.matchMedia
  ? window.matchMedia('(prefers-color-scheme: dark)')
  : null

function lerTemaSalvo() {
  try {
    return localStorage.getItem(CHAVE) || 'claro'
  } catch {
    return 'claro'
  }
}

function aplicar() {
  const escuro = tema.value === 'escuro' || (tema.value === 'automatico' && midiaEscura?.matches)
  document.documentElement.setAttribute('data-bs-theme', escuro ? 'dark' : 'light')
}

function definirTema(novo) {
  tema.value = novo
  try {
    localStorage.setItem(CHAVE, novo)
  } catch { /* Sem acesso ao armazenamento: o tema vale só nesta visita. */ }
  aplicar()
}

let iniciado = false
export function iniciarTema() {
  if (iniciado) return
  iniciado = true
  aplicar()
  midiaEscura?.addEventListener?.('change', () => {
    if (tema.value === 'automatico') aplicar()
  })
}

export function useTema() {
  return { tema, definirTema }
}
