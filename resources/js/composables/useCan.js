import { usePage } from '@inertiajs/vue3'

export function useCan() {
  const page = usePage()

  const can = (slug) => {
    if (!slug) return true
    if (page.props.auth?.is_super) return true
    const perms = page.props.auth?.permissions || []
    if (perms.includes(slug) || perms.includes('*')) return true
    if (slug.endsWith('.read')) {
      return perms.includes(slug.replace(/\.read$/, '.write'))
    }
    return false
  }

  const canAny = (...slugs) => slugs.some((slug) => can(slug))

  return { can, canAny }
}
