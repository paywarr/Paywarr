/* Studio V3 prototypes: what the server would tell the editor. Everything here is simulated. */
window.Studio = {};
(S => {
const t = (name, font, mode, c, note, extra = {}) => ({ name, font, mode, note, tokens: { accent: c[0], onAccent: c[1], background: c[2], surface: c[3], ink: c[4], muted: c[5], line: c[6], second: c[7], radius: 12, space: 24, scale: 100, weight: 600, shadow: 'soft', border: 1, ...extra } });
S.THEMES = {
  default: t('Paywarr Default', 'Instrument Sans', 'light', ['#2748d7', '#ffffff', '#edf0f3', '#fbfcfd', '#161a20', '#59626e', '#d3d9e0', '#2748d7'], 'Quiet and neutral, for any kind of shop', { radius: 16 }),
  meridian: t('Meridian', 'Hanken Grotesk', 'dark', ['#e2c183', '#10131a', '#0c0e13', '#13161d', '#f3f1ec', '#a0a2ac', '#2b2e38', '#a98a4e'], 'Graphite, champagne and rings of time', { radius: 10, weight: 350, shadow: 'none' }),
  nova: t('Nova', 'Geologica', 'dark', ['#a0e4f9', '#142434', '#15263a', '#2c4a62', '#f4f8fb', '#cbdcea', '#55708a', '#83dfc9'], 'Slate and ice under northern light', { radius: 14, weight: 420 }),
  ember: t('Ember', 'Mona Sans', 'dark', ['#f0d9b8', '#261c12', '#262220', '#3a3532', '#f8f3ec', '#cac0b9', '#5d5551', '#cf8f6a'], 'Warm charcoal, every subscription its own metal', { radius: 18, weight: 560, shadow: 'deep' }),
  jade: t('Jade', 'Schibsted Grotesk', 'dark', ['#d9dade', '#17181c', '#17181c', '#25262d', '#f0f0f1', '#acadb5', '#3a3b44', '#36d39b'], 'Brushed metal with light in the seams', { radius: 6, weight: 560, shadow: 'deep' }),
  crimson: t('Crimson', 'Archivo', 'dark', ['#ba1c1c', '#ffffff', '#101113', '#1b1c20', '#fafafa', '#b7babf', '#33353a', '#ff6b61'], 'Graphite slabs, red for what is under way', { radius: 8, weight: 600, shadow: 'deep' }),
};
S.TOKENS = [
  { id: 'accent', name: 'Accent', group: 'Colours', type: 'color', help: 'Main buttons and what is chosen' },
  { id: 'onAccent', name: 'Text on accent', group: 'Colours', type: 'color' },
  { id: 'background', name: 'Page', group: 'Colours', type: 'color' },
  { id: 'surface', name: 'Cards', group: 'Colours', type: 'color' },
  { id: 'ink', name: 'Text', group: 'Colours', type: 'color' },
  { id: 'muted', name: 'Quiet text', group: 'Colours', type: 'color' },
  { id: 'line', name: 'Lines', group: 'Colours', type: 'color' },
  { id: 'scale', name: 'Text size', group: 'Type', type: 'range', min: 85, max: 130, step: 5, unit: '%' },
  { id: 'weight', name: 'Heading weight', group: 'Type', type: 'range', min: 300, max: 800, step: 50, unit: '' },
  { id: 'space', name: 'Room between parts', group: 'Space', type: 'range', min: 8, max: 56, step: 4, unit: 'px' },
  { id: 'radius', name: 'Corners', group: 'Shape', type: 'range', min: 0, max: 28, step: 2, unit: 'px' },
  { id: 'border', name: 'Border', group: 'Shape', type: 'range', min: 0, max: 3, step: 1, unit: 'px' },
  { id: 'shadow', name: 'Shadow', group: 'Shape', type: 'choice', options: ['none', 'soft', 'deep'] },
];
S.PRESETS = [
  { id: 'theme', name: 'As the theme', tokens: {} },
  { id: 'calm', name: 'Calm', tokens: { space: 36, radius: 20, scale: 105, shadow: 'none' } },
  { id: 'compact', name: 'Compact', tokens: { space: 12, radius: 4, scale: 90 } },
  { id: 'bold', name: 'Bold', tokens: { weight: 800, scale: 115, radius: 0, border: 2, shadow: 'none' } },
];

/* Where a customer is with the shop. Each stage is a complete simulated customer. */
S.STAGES = [
  { id: 'guest', name: 'Guest', long: 'Not signed in', services: [], hue: 'guest' },
  { id: 'new', name: 'New', long: 'Signed in, nothing bought', first: 'Alex', services: [], credit: 0, hue: 'new' },
  { id: 'active', name: 'Active', long: 'Pays and uses the service', first: 'Alex', services: [{ name: 'Family', price: '$12.00', renews: 19, state: 'Active' }], credit: 8, hue: 'active' },
  { id: 'many', name: 'Several', long: 'Three services at once', first: 'Alex', services: [{ name: 'Family', price: '$12.00', renews: 19, state: 'Active' }, { name: 'Web hosting', price: '$6.00', renews: 4, state: 'Active' }, { name: 'Music', price: '$4.00', renews: 27, state: 'Active' }], credit: 8, hue: 'active' },
  { id: 'unpaid', name: 'Unpaid', long: 'An invoice is waiting', first: 'Alex', services: [{ name: 'Family', price: '$12.00', renews: -2, state: 'Payment waiting' }], invoice: { no: '1042', total: '$12.00', due: '29 Dec' }, credit: 0, hue: 'unpaid' },
  { id: 'expired', name: 'Expired', long: 'The service has ended', first: 'Alex', services: [{ name: 'Family', price: '$12.00', renews: null, state: 'Ended' }], credit: 0, hue: 'expired' },
];
S.DATA = [['fresh', 'Up to date'], ['stale', 'Two hours old'], ['missing', 'No answer'], ['loading', 'Loading'], ['denied', 'No access']];
S.SHOPS = {
  media: { name: 'Media hosting', caps: ['media', 'stats', 'requests', 'seasons'] },
  commerce: { name: 'Ordinary shop', caps: ['seasons'] },
};
S.CAPS = {
  media: { name: 'a media server', fix: 'Connect one under Integration Center' },
  stats: { name: 'a statistics program', fix: 'Connect Tracearr or Tautulli under Integration Center' },
  requests: { name: 'a request service', fix: 'Connect Seerr under Integration Center' },
  seasons: { name: 'Paywarr Seasons', fix: 'Turn it on under Extensions' },
  loyalty: { name: 'the extension Loyalty Cards', fix: 'It is installed but turned off. Turn it on under Extensions' },
};

/* Widgets. "in": what may hold it. "caps": what it needs. A variant with "themes" is drawn by those themes only. */
const text = (id, name, more = {}) => ({ id, name, type: 'text', ...more });
const pick = (id, name, options, more = {}) => ({ id, name, type: 'choice', options, ...more });
const num = (id, name, min, max, more = {}) => ({ id, name, type: 'range', min, max, step: 1, unit: '', ...more });
const W = (name, cat, icon, desc, o = {}) => ({ name, cat, icon, desc, props: [], variants: [['standard', 'Standard']], defaults: {}, by: 'Paywarr', ...o });
S.WIDGETS = {
  'core.section': W('Section', 'Layout', 'section', 'A band across the page that holds other parts', { box: true, root: true, props: [pick('tone', 'Ground', ['page', 'card', 'accent']), pick('width', 'Width', ['page', 'narrow', 'full'])], defaults: { tone: 'page', width: 'page' } }),
  'core.columns': W('Columns', 'Layout', 'columns', 'Two to four parts side by side', { box: true, flow: 'x', props: [num('columns', 'Columns', 1, 4, { device: true })], variants: [['equal', 'Equal'], ['lead', 'First one wider']], defaults: { columns: 2 } }),
  'core.grid': W('Grid', 'Layout', 'grid', 'Rows of equal parts', { box: true, flow: 'x', props: [num('columns', 'Columns', 1, 4, { device: true })], defaults: { columns: 3 } }),
  'core.divider': W('Divider', 'Layout', 'divider', 'A line between two parts', { variants: [['line', 'Line'], ['space', 'Only space']] }),
  'core.hero': W('Hero', 'Content', 'hero', 'The first thing people read', { props: [text('title', 'Title', { vars: true }), text('text', 'Text', { long: true, vars: true }), text('button', 'Button'), { id: 'link', name: 'Goes to', type: 'link' }], variants: [['left', 'To the left'], ['center', 'Centred'], ['picture', 'With picture']], defaults: { title: 'Everything you like, in one place', text: 'Pick a plan and be ready in two minutes.', button: 'See plans', link: 'shop' } }),
  'core.text': W('Text', 'Content', 'text', 'A heading and a few lines', { props: [text('title', 'Heading', { vars: true }), text('text', 'Text', { long: true, vars: true })], variants: [['plain', 'Plain'], ['card', 'On a card']], defaults: { title: 'Good to know', text: 'Write something here.' } }),
  'core.image': W('Image', 'Content', 'image', 'A picture from your files', { props: [text('alt', 'Describe the picture', { need: 'People who cannot see it hear this text' }), pick('ratio', 'Shape', ['wide', 'square', 'tall'])], defaults: { alt: '', ratio: 'wide' } }),
  'core.banner': W('Banner', 'Content', 'banner', 'One message that should be seen', { props: [text('text', 'Text', { vars: true }), text('button', 'Button'), { id: 'link', name: 'Goes to', type: 'link' }], variants: [['quiet', 'Quiet'], ['accent', 'In the accent']], defaults: { text: 'New: pay by the year and save two months', button: 'Read more', link: 'shop' } }),
  'core.button': W('Button', 'Content', 'button', 'A link that stands out', { props: [text('button', 'Text'), { id: 'link', name: 'Goes to', type: 'link' }], variants: [['main', 'Main'], ['quiet', 'Quiet']], defaults: { button: 'Contact us', link: 'support' } }),
  'core.faq': W('Questions', 'Content', 'faq', 'Questions and answers that fold out', { props: [text('title', 'Heading'), num('count', 'How many', 2, 5)], defaults: { title: 'Questions people ask', count: 3 } }),
  'shop.plans': W('Plans', 'Commerce', 'plans', 'Your products with price and button', { props: [num('count', 'How many', 2, 4), text('title', 'Heading')], variants: [['cards', 'Cards'], ['rows', 'Rows'], ['orbit', 'Orbit', ['meridian']]], defaults: { count: 3, title: 'Plans' } }),
  'shop.subscriptions': W('Subscriptions', 'Commerce', 'subs', 'What the customer has, and when it renews', { signed: true, props: [text('title', 'Heading')], variants: [['cards', 'Cards'], ['rows', 'Rows'], ['rings', 'Rings', ['meridian']], ['metal', 'Metal cards', ['ember']]], defaults: { title: 'Your subscriptions' } }),
  'shop.invoices': W('Invoices', 'Commerce', 'invoice', 'The latest invoices and what is due', { signed: true, props: [text('title', 'Heading'), num('count', 'How many', 1, 5)], variants: [['list', 'List'], ['next', 'Only the next one']], defaults: { title: 'Billing', count: 3 } }),
  'shop.credit': W('Account credit', 'Commerce', 'credit', 'Money that is ready to use', { signed: true, defaults: {} }),
  'shop.renewal': W('Next renewal', 'Commerce', 'renewal', 'Counts the days until the next payment', { signed: true, variants: [['days', 'Days left'], ['bar', 'As a bar']], defaults: {} }),
  'media.continue': W('Continue watching', 'Media', 'play', 'What the customer has started and not finished', { signed: true, caps: ['media', 'stats'], props: [text('title', 'Heading'), num('count', 'How many', 2, 6)], variants: [['wide', 'Wide pictures'], ['lead', 'One large, the rest small']], defaults: { title: 'Continue watching', count: 4 } }),
  'media.added': W('Recently added', 'Media', 'added', 'New on the media servers', { caps: ['media'], props: [text('title', 'Heading'), num('count', 'How many', 3, 8)], variants: [['posters', 'Posters'], ['list', 'List']], defaults: { title: 'New this week', count: 6 } }),
  'media.requests': W('Requests', 'Media', 'request', 'What the customer has asked for', { signed: true, caps: ['media', 'requests'], props: [text('title', 'Heading')], defaults: { title: 'Your requests' } }),
  'media.status': W('Server status', 'Media', 'status', 'Whether everything is running', { caps: ['media'], variants: [['rows', 'Rows'], ['line', 'One line']], defaults: {} }),
  'stats.minutes': W('Time watched', 'Statistics', 'stats', 'The last 30 days, from the statistics program', { signed: true, caps: ['stats'], variants: [['bars', 'Bars'], ['number', 'Only the number']], defaults: {} }),
  'stats.spend': W('Paid this year', 'Statistics', 'spend', 'The sum of paid invoices', { signed: true, defaults: {} }),
  'seasons.calendar': W('Christmas calendar', 'Extensions', 'season', 'Doors that are ready to open', { signed: true, caps: ['seasons'], by: 'Paywarr Seasons', defaults: {} }),
  'loyalty.stamps': W('Stamp card', 'Extensions', 'stamp', 'A stamp for every month as a customer', { signed: true, caps: ['loyalty'], by: 'Loyalty Cards', defaults: {} }),
};
S.CATS = ['Layout', 'Content', 'Commerce', 'Media', 'Statistics', 'Extensions'];

/* Page contracts: slots belong to Paymenter and stay where they are; regions are free, within "only". */
const slot = (id, name, why) => ({ slot: id, name, why }), region = (id, name, only) => ({ region: id, name, only });
S.PAGES = {
  home: { name: 'Front page', who: 'Everyone', group: 'Shop', path: '/', layout: [slot('access', 'Shop access', 'Tells guests how to get in when the shop is closed.'), region('hero', 'Top'), region('main', 'Main'), region('end', 'Bottom')] },
  shop: { name: 'Shop', who: 'Everyone', group: 'Shop', path: '/products', layout: [region('top', 'Above the products', ['core.', 'shop.']), slot('products', 'Products and prices', 'Prices and stock come from your products and cannot be drawn by hand.'), region('end', 'Below the products', ['core.'])] },
  checkout: { name: 'Checkout', who: 'Everyone', group: 'Shop', path: '/cart', layout: [region('top', 'Above the cart', ['core.text', 'core.banner', 'core.image']), slot('cart', 'Cart and options', 'The customer must be able to see and change what is bought.'), slot('totals', 'Total and tax', 'The price must be visible before anyone pays.'), slot('pay', 'Payment', 'Belongs to the payment service.'), region('help', 'Help below', ['core.text', 'core.faq'])] },
  dashboard: { name: 'Home for customers', who: 'Signed in', group: 'Account', path: '/dashboard', layout: [slot('membership', 'Membership and notices', 'Tells customers about access, outages and payment. It has to be seen.'), region('main', 'Main'), slot('extensions', 'From extensions', 'Installed extensions may show something here.'), region('end', 'Bottom')] },
  watch: { name: 'Watch', who: 'Signed in', group: 'Account', path: '/watch', caps: ['media'], layout: [region('main', 'Main', ['core.', 'media.', 'stats.'])] },
  subscriptions: { name: 'Subscriptions', who: 'Signed in', group: 'Account', path: '/services', layout: [region('top', 'Above the list'), slot('services', 'List of subscriptions', 'Cancel, upgrade and pay must always be within reach.'), region('end', 'Below the list')] },
  billing: { name: 'Billing', who: 'Signed in', group: 'Account', path: '/invoices', layout: [region('top', 'Above the invoices', ['core.', 'shop.']), slot('invoices', 'Invoices', 'Customers have a right to their invoices.'), region('end', 'Below the invoices', ['core.'])] },
  login: { name: 'Sign in', who: 'Guests', group: 'Ways in', path: '/login', layout: [region('brand', 'Beside the form', ['core.text', 'core.image', 'core.banner']), slot('login', 'Sign-in form', 'Security depends on it.')] },
};
S.ROUTES = {
  home: ['Front page', 'home'], shop: ['Shop', 'plans'], dashboard: ['Home', 'home'], watch: ['Watch', 'play', ['media']], stats: ['My stats', 'stats', ['stats']], subscriptions: ['Subscriptions', 'subs'],
  billing: ['Billing', 'invoice', null, 'Customers must be able to find what they owe'], support: ['Support', 'faq'], account: ['Account', 'user', null, 'Sign-in, password and sign-out are here'], news: ["What's new", 'banner'], devices: ['My devices', 'status', ['media']], calendar: ['Christmas calendar', 'season', ['seasons']],
};
S.NAVS = [
  { id: 'sidebar', name: 'Sidebar', on: ['desktop', 'tablet'], note: 'Room for many links' }, { id: 'collapsible', name: 'Folding sidebar', on: ['desktop', 'tablet'], note: 'Icons until you point at it' },
  { id: 'top', name: 'Top bar', on: ['desktop', 'tablet', 'mobile'], note: 'Up to six links, then More' }, { id: 'dock', name: 'Floating dock', on: ['desktop', 'tablet', 'mobile'], note: 'Five links, the rest under More' },
  { id: 'bottom', name: 'Bottom bar', on: ['tablet', 'mobile'], note: 'Within reach of the thumb' }, { id: 'hybrid', name: 'Top and bottom', on: ['tablet', 'mobile'], note: 'Account at the top, places at the bottom' },
];
S.DEVICES = { desktop: { name: 'Desktop', w: 1280, h: 860 }, tablet: { name: 'Tablet', w: 768, h: 960 }, mobile: { name: 'Phone', w: 390, h: 800 }, small: { name: 'Small phone', w: 320, h: 680, as: 'mobile' } };
S.VARS = [
  { id: 'customer.first', name: 'First name', cat: 'Customer', desc: 'What the customer is called', formats: ['as written'], fallback: 'there', get: s => s.first },
  { id: 'customer.credit', name: 'Account credit', cat: 'Customer', desc: 'Money ready to use', formats: ['$8.00', '8'], fallback: 'no credit', get: (s, f) => s.credit == null ? null : f === '8' ? '' + s.credit : '$' + s.credit.toFixed(2) },
  { id: 'service.name', name: 'Subscription', cat: 'Subscription', desc: 'The next one to renew', formats: ['as written'], fallback: 'your plan', get: s => s.services[0]?.name },
  { id: 'service.renews', name: 'Renewal date', cat: 'Subscription', desc: 'When the next payment is taken', formats: ['14 January', '14/01', 'in 19 days'], fallback: 'no date yet', get: (s, f) => { const d = s.services[0]?.renews; if (d == null || d < 0) return null; const x = new Date(Date.UTC(2026, 11, 26 + d)); return f === '14/01' ? x.toLocaleDateString('en-GB', { day: '2-digit', month: '2-digit', timeZone: 'UTC' }) : f === 'in 19 days' ? `in ${d} days` : x.toLocaleDateString('en-GB', { day: 'numeric', month: 'long', timeZone: 'UTC' }); } },
  { id: 'invoice.total', name: 'Amount due', cat: 'Billing', desc: 'The oldest unpaid invoice', formats: ['$12.00'], fallback: 'nothing', get: s => s.invoice?.total },
  { id: 'watch.time', name: 'Time watched', cat: 'Media', desc: 'The last 30 days', caps: ['stats'], formats: ['14 h 20 min', '14 hours'], fallback: 'unknown', provider: true, get: (s, f) => s.services.length ? (f === '14 hours' ? '14 hours' : f) : null },
  { id: 'shop.name', name: 'Shop name', cat: 'Shop', desc: 'From your settings', formats: ['as written'], fallback: '', get: () => 'Harbor' },
];
S.SEASONS = [['none', 'No season', ''], ['christmas', 'Christmas', '1 to 26 December'], ['newyear', 'New Year', '30 December to 2 January'], ['spring', 'Spring', '20 March to 10 April'], ['halloween', 'Halloween', '24 to 31 October']];
S.EFFECTS = [['none', 'Still'], ['rise', 'Rise into view'], ['count', 'Numbers count up', ['stats.', 'shop.credit', 'shop.renewal']], ['glow', 'Light follows the pointer', ['shop.', 'core.hero', 'core.banner']]];
const P = { home: 'M4 11 12 4l8 7v9h-5v-6H9v6H4z', section: 'M3 5h18v14H3zM3 10h18', columns: 'M3 5h18v14H3zM12 5v14', grid: 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z', divider: 'M3 12h18M7 6h10M7 18h10', hero: 'M3 4h18v16H3zM6 9h8M6 13h5', text: 'M5 6h14M12 6v13', image: 'M3 5h18v14H3zM3 16l5-5 4 4 3-3 6 5', banner: 'M3 8h18v8H3zM7 12h6', button: 'M4 8h16v8H4zM9 12h6', faq: 'M12 21a9 9 0 1 0-9-9c0 3 1 4 1 6l-1 3 3-1c2 1 4 1 6 1zM9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.7.3-1 .7-1 1.4M12 16v.2', plans: 'M3 8h5v9H3zM10 5h5v12h-5zM17 8h4v9h-4z', subs: 'M4 7h16v11H4zM4 11h16M7 15h3', invoice: 'M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6', credit: 'M3 7h16v12H3zM15 13h6M3 7l12-3v3', renewal: 'M20 12a8 8 0 1 1-2.4-5.7M20 3v5h-5M12 8v4l3 2', play: 'M7 4v16l13-8z', added: 'M4 5h10v14H4zM18 9v6M15 12h6', request: 'M12 4v12M7 11l5 5 5-5M5 20h14', status: 'M4 5h16v6H4zM4 13h16v6H4zM8 8v.1M8 16v.1', stats: 'M4 20V10M10 20V4M16 20v-7M21 20H3', spend: 'M12 3v18M16 7H10a2.5 2.5 0 0 0 0 5h4a2.5 2.5 0 0 1 0 5H7', season: 'M12 3l4 6h-2l4 6H6l4-6H8zM12 15v5', stamp: 'M4 6h16v12H4zM8 10v.1M12 10v.1M16 10v.1M8 14v.1M12 14v.1', user: 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 20c1-4 4-6 8-6s7 2 8 6',
  up: 'M12 19V5M6 11l6-6 6 6', down: 'M12 5v14M6 13l6 6 6-6', copy: 'M8 8h12v12H8zM4 16V4h12', trash: 'M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13', eye: 'M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12zM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6z', eyeoff: 'M3 3l18 18M10 6c7-2 12 6 12 6l-3 4M6 8c-3 2-4 4-4 4s4 7 10 7l4-1', lock: 'M6 11h12v9H6zM8 11V8a4 4 0 0 1 8 0v3', drag: 'M9 6v.1M15 6v.1M9 12v.1M15 12v.1M9 18v.1M15 18v.1', plus: 'M12 5v14M5 12h14', close: 'M6 6l12 12M18 6L6 18', undo: 'M9 7L4 12l5 5M4 12h10a6 6 0 0 1 6 6', redo: 'M15 7l5 5-5 5M20 12H10a6 6 0 0 0-6 6', desktop: 'M3 4h18v12H3zM8 20h8M12 16v4', tablet: 'M5 3h14v18H5zM11 18h2', mobile: 'M7 3h10v18H7zM11 18h2', search: 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM16 16l5 5', full: 'M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5', sun: 'M12 16a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M5 19l2-2M17 7l2-2', moon: 'M20 14A8 8 0 0 1 10 4a8 8 0 1 0 10 10z', check: 'M5 13l4 4L19 7', warn: 'M12 4L2 20h20zM12 10v5M12 17.5v.1', history: 'M4 12a8 8 0 1 0 3-6.2M4 4v4h4M12 8v4l3 2', code: 'M8 7l-5 5 5 5M16 7l5 5-5 5', nav: 'M4 6h16M4 12h16M4 18h16', brush: 'M4 20c4 0 5-2 5-4l3 3c-1 2-4 3-8 1zM10 15L20 4l-7 13', layers: 'M12 4l9 5-9 5-9-5zM3 14l9 5 9-5', motion: 'M3 8h10M3 12h14M3 16h8M17 8l4 4-4 4', link: 'M10 14a4 4 0 0 0 6 0l3-3a4 4 0 0 0-6-6l-1 1M14 10a4 4 0 0 0-6 0l-3 3a4 4 0 0 0 6 6l1-1', more: 'M5 12v.1M12 12v.1M19 12v.1', right: 'M9 5l7 7-7 7', move: 'M12 3v18M3 12h18M9 6l3-3 3 3M9 18l3 3 3-3M6 9l-3 3 3 3M18 9l3 3-3 3', page: 'M6 3h9l4 4v14H6zM15 3v4h4', share: 'M12 3l8 4.5v9L12 21l-8-4.5v-9zM12 12l8-4.5M12 12v9M12 12L4 7.5', var: 'M8 4c-3 0-3 2-3 4s0 4-2 4c2 0 2 2 2 4s0 4 3 4M16 4c3 0 3 2 3 4s0 4 2 4c-2 0-2 2-2 4s0 4-3 4' };
S.icon = (n, s = 18) => `<svg class="i" width="${s}" height="${s}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="${n === 'drag' || n === 'more' ? 2.8 : 1.7}" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${P[n] || P.section}"/></svg>`;
S.esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

/* The draft every prototype starts from: a child of Meridian. */
let n = 0; const node = (type, props = {}, children, more = {}) => ({ id: 'n' + (++n), type, version: 1, variant: S.WIDGETS[type].variants[0][0], props: { ...S.WIDGETS[type].defaults, ...props }, ...(S.WIDGETS[type].box ? { children: children || [] } : {}), ...more });
S.start = () => { n = 0; return {
  schema: 1, contract: 1, parent: 'meridian', name: 'Harbor winter', tokens: { radius: 14 }, dark: 'theme', motion: 'full', season: 'none',
  pages: {
    home: { tokens: {}, regions: { hero: [node('core.hero')], main: [node('shop.plans'), node('core.columns', { columns: 2 }, [node('core.text', { title: 'Ready in minutes', text: 'You get a mail with your sign-in as soon as you have paid.' }, 0, { variant: 'card' }), node('core.text', { title: 'Stop when you like', text: 'No fixed term. Your last day is always shown.' }, 0, { variant: 'card' })], { at: { mobile: { columns: 1 } } })], end: [node('core.faq')] } },
    shop: { tokens: {}, regions: { top: [node('core.text', { title: 'Find your plan', text: 'Every plan can be changed later.' })], end: [] } },
    checkout: { tokens: {}, regions: { top: [], help: [node('core.faq', { title: 'About paying', count: 2 })] } },
    dashboard: { tokens: {}, regions: { main: [node('core.text', { title: 'Hello {{customer.first|as written|there}}', text: '{{service.name|as written|Your plan}} renews {{service.renews|14 January|no date yet}}.' }), node('shop.subscriptions', {}, 0, { variant: 'rings' }), node('core.columns', { columns: 2 }, [node('media.continue', { count: 2 }), node('shop.invoices')], { at: { mobile: { columns: 1 } } }), node('stats.minutes')], end: [node('core.banner', {}, 0, { when: { stages: ['new', 'expired'] } })] } },
    watch: { tokens: {}, regions: { main: [node('media.continue', {}, 0, { variant: 'lead' }), node('media.added'), node('media.requests')] } },
    subscriptions: { tokens: {}, regions: { top: [], end: [node('shop.credit')] } }, billing: { tokens: {}, regions: { top: [node('shop.renewal')], end: [] } },
    login: { tokens: {}, regions: { brand: [node('core.text', { title: 'Welcome back', text: 'Sign in to see your plan and your invoices.' })] } },
  },
  navigation: { preset: { desktop: 'sidebar', tablet: 'collapsible', mobile: 'bottom' }, items: [{ id: 'm1', route: 'dashboard' }, { id: 'm2', route: 'watch' }, { id: 'm3', route: 'subscriptions' }, { id: 'm4', route: 'billing' }, { id: 'm5', label: 'Help', icon: 'faq', children: [{ id: 'm6', route: 'support' }, { id: 'm7', route: 'news' }] }, { id: 'm8', route: 'account' }] },
  css: { global: '', page: {}, node: {} }, shared: {}, templates: {},
}; };
})(window.Studio);
