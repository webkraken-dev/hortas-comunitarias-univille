import { computed } from 'vue'
import { useStore } from 'vuex'
import { useRouter } from 'vue-router'
import { MENU, MENU_PLATAFORMA } from '@/config/menu'
import { podeAcessar, ehPlataforma } from '@/utils/permissoes'

// Menu já filtrado para o perfil logado: só entram as páginas que o router libera para o cargo.
export function useMenu() {
  const store = useStore()
  const router = useRouter()
  const cargoSlug = computed(() => store.getters['auth/cargoSlug'])

  const secoes = computed(() => {
    const canteirista = cargoSlug.value === 'canteirista'
    // A plataforma tem menu próprio: não enxerga nada de associação, horta ou canteirista
    const menu = ehPlataforma(cargoSlug.value) ? MENU_PLATAFORMA : MENU
    return menu
      .map(secao => ({
        secao: secao.secao,
        itens: secao.itens
          .filter(item => podeAcessar(router.resolve(item.to), cargoSlug.value))
          .map(item => ({ ...item, label: (canteirista && item.labelCanteirista) || item.label }))
      }))
      .filter(secao => secao.itens.length > 0)
  })

  const itens = computed(() => secoes.value.flatMap(s => s.itens))

  return { secoes, itens, cargoSlug }
}
