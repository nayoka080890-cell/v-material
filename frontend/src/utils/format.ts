export function formatMoney(value: any) {
  if (value === null || value === undefined || value === '') return '0'

  const number = Number(String(value).replace(/\s/g, '').replace(',', '.'))

  if (isNaN(number)) return '0'

  return number.toLocaleString('en-US').replace(/,/g, ' ')
}