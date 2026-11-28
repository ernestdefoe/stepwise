import app from 'flarum/forum/app';

/** An amount in minor units in the forum's currency, the reader's way: "$15", "$12.50", "15 €". */
export function formatMoney(minor: number): string {
  const currency = app.forum.attribute<string>('stepwiseCurrency');
  try {
    return new Intl.NumberFormat(app.translator.getLocale?.() || undefined, {
      style: 'currency',
      currency,
      minimumFractionDigits: minor % 100 ? 2 : 0,
    }).format(minor / 100);
  } catch {
    // An unknown currency code: the number and the code, as the server writes it.
    return `${minor % 100 ? (minor / 100).toFixed(2) : minor / 100} ${currency}`;
  }
}
