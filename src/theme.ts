// MyDhiranBook tokens, matched to the web app (oxblood cloth, warm paper).
export const color = {
  cloth: '#7a1a1d', clothDark: '#5c1214', clothTint: '#f1dede', onCloth: '#ffffff', onClothSoft: 'rgba(255,255,255,0.78)',
  paper: '#f7f3ee', card: '#ffffff', ink: '#1c1917', soft: '#57534e', line: '#e7e0d8',
  accent: '#1d2a4a', danger: '#b42318', dangerBg: '#fdecea', warn: '#92590a', warnBg: '#fdf3e0', ok: '#1b6b3a', okBg: '#e6f4ea',
};
export const space = { xs: 4, sm: 8, md: 16, lg: 24, xl: 32 };
export const radius = { sm: 8, md: 12, lg: 16 };
export const font = { body: 15, small: 12.5, title: 20, big: 26 }; // body text is regular weight; bold is kept for the one number or title that matters on a screen
export const touch = 44; // minimum touch target
// Tablets: content stops at a readable width and sits in the middle instead of stretching edge to edge. Spread into a scroll/list contentContainerStyle.
export const readable = { width: '100%', maxWidth: 640, alignSelf: 'center' } as const;
export const display = 34; // the one big title on the sign-in screen
export const placeholder = '#a8a29e';

// Loan status pill colours: active green, awaiting evidence amber, closed/renewed grey, forfeited/cancelled red.
const grey = { fg: color.soft, bg: '#ece7e1' };
const red = { fg: color.danger, bg: color.dangerBg };
export const statusTone: Record<string, { fg: string; bg: string }> = {
  active: { fg: color.ok, bg: color.okBg },
  pending_evidence: { fg: color.warn, bg: color.warnBg },
  closed: grey, renewed: grey,
  forfeited: red, cancelled: red,
};
export const toneFor = (status: string) => statusTone[status] ?? grey;
