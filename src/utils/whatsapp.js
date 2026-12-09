import { storeConfig } from '@/config/store.js'

export function normalizeWhatsappNumber(raw) {
  let digits = String(raw || '').replace(/\D+/g, '')
  if (!digits) return ''
  if (digits.startsWith('00')) {
    digits = digits.slice(2)
  }
  if (digits.startsWith('0') && digits.length === 11) {
    digits = '2' + digits
  }
  return digits
}

export function buildWhatsappUrl(message = '', customNumber = null) {
  const number = normalizeWhatsappNumber(customNumber || storeConfig.whatsapp || storeConfig.phone)
  const base = number ? `https://wa.me/${number}` : 'https://wa.me/'
  if (!message) return base
  return `${base}?text=${encodeURIComponent(message)}`
}

export function buildProductWhatsappUrl(product) {
  const name = product?.name || 'المنتج'
  const url = typeof window !== 'undefined' && product?.slug
    ? `${window.location.origin}/p/${product.slug}`
    : ''
  const text = url
    ? `السلام عليكم، عايز أستفسر عن سعر وتوفر المنتج ده:\n${name}\n${url}`
    : `السلام عليكم، عايز أستفسر عن سعر وتوفر المنتج ده: ${name}`
  return buildWhatsappUrl(text)
}
