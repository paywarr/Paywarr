// The shared set-up engine's content. A field: key | label | kind | example | help | '!' required, '+' only in Advanced. Every test is simulated.
const rows = (s) => s.trim().split('\n').map((r) => { const [key, name, kind, example = '', help = '', flag = ''] = r.split('|'); return { key, name, kind, example, help, need: flag.includes('!'), more: flag.includes('+') }; });
const kr = (v) => (Array.isArray(v) ? v.join(', ') : v === true ? 'Ja' : v === false || v === undefined || v === '' ? '–' : v);
const PAY = {
  stripe: ['Stripe', 'Kort og digitale tegnebøger. Kan trække fornyelser automatisk.', 'bank-card-line', `stripe_publishable_key|Offentlig nøgle|t|pk_test_eksempel|I Stripe under Developers, API keys.|!
stripe_secret_key|Begrænset nøgle|p|rk_test_eksempel|Lav en nøgle med færrest mulige rettigheder. Den vises aldrig igen.|!
stripe_create_customers|Opret kunden med navn og adresse i Stripe|b|||+`, 'Stripe svarer. Butikkens webhook er oprettet, og kontoen tager imod USD.'],
  paypal: ['PayPal', 'Betaling fra en PayPal-konto.', 'paypal-line', `client_id|Client ID|t|eksempel-id|Fra jeres app i PayPal Developer.|!
client_secret|Client Secret|p|eksempel||!
webhook_id|Webhook ID|t|WH-eksempel|Fra samme app, under Webhooks.|!
paypal_support_billing_agreements|Tillad automatiske fornyelser|b||PayPal skal først have godkendt det for jeres konto.|+`, 'PayPal svarer, og webhooken hører til denne app.'],
  mollie: ['Mollie', 'Kort og lokale metoder i Europa.', 'bank-line', `api_key|API-nøgle|p|test_eksempel|Begynder med test_ eller live_.|!`, 'Mollie svarer. Tre betalingsmetoder er åbne på kontoen.'],
  btcpay: ['BTCPay Server', 'Bitcoin direkte til jeres egen tegnebog.', 'bit-coin-line', `live_url|Serverens adresse|t|https://btcpay.example.com|Begynder med https://.|!
live_store|Butikkens ID i BTCPay|t|eksempel-butik||!
live_api_key|API-nøgle|p|eksempel|Kun denne butik: se indstillinger, se fakturaer, lave fakturaer.|!
live_webhook_secret|Webhookens hemmelighed|p|eksempel|Fra webhooken i BTCPay Server.|!
lightning|Tilbyd også Lightning|b||Kræver en Lightning-node på butikken.|
live_required_confirmations|Bekræftelser, før betalingen tæller|s:1,2,6|6|Flere er sikrere og langsommere.|+`, 'BTCPay Server svarer. Nøglen har netop de rettigheder, der skal bruges.'],
  monero: ['MoneroPay', 'Monero direkte til jeres egen tegnebog.', 'coin-line', `url|Serverens adresse|t|https://moneropay.example.com||!
secret|Hemmelig nøgle|p|eksempel||!`, 'MoneroPay svarer, og tegnebogen er synkroniseret.'],
};
const APPS = {
  seerr: ['Seerr', 'Kunderne ønsker film og serier', 'Ønsker og nye titler', 'inbox-line', 'Fandt 214 ønsker og 3 kvalitetsprofiler.'], sonarr: ['Sonarr', 'Henter serier', 'Ønsker og nye titler', 'tv-line', 'Sonarr svarer. Fandt 2 kvalitetsprofiler og 1 mappe.'], radarr: ['Radarr', 'Henter film', 'Ønsker og nye titler', 'movie-line', 'Radarr svarer. Fandt 3 kvalitetsprofiler og 2 mapper.'], lidarr: ['Lidarr', 'Henter musik', 'Ønsker og nye titler', 'music-2-line', 'Lidarr svarer. Fandt 1 kvalitetsprofil.'], prowlarr: ['Prowlarr', 'Holder styr på kilderne', 'Ønsker og nye titler', 'search-eye-line', 'Prowlarr svarer. 8 kilder er slået til.'], bazarr: ['Bazarr', 'Henter undertekster', 'Ønsker og nye titler', 'closed-captioning-line', 'Bazarr svarer.'],
  tracearr: ['Tracearr', 'Afspilning lige nu og historik', 'Afspilning', 'radar-line', 'Tracearr svarer og viser afspilning på 2 servere.'], tautulli: ['Tautulli', 'Historik fra Plex', 'Afspilning', 'bar-chart-2-line', 'Tautulli svarer.'], uptimekuma: ['Uptime Kuma', 'Oppetid på statussiden', 'Fællesskab og advarsler', 'heart-pulse-line', 'Uptime Kuma svarer. Fandt 5 overvågninger.'],
};
const MEDIA = { jellyfin: ['Jellyfin', 'Bruger og adgang laves automatisk'], plex: ['Plex', 'Kunden inviteres med sin egen Plex-konto'], emby: ['Emby', 'Bruger og adgang laves automatisk'], silo: ['Silo', 'Bruger og adgang laves automatisk'] };
const cards = (o, icon) => Object.entries(o).map(([id, x]) => [id, x[0], x[1], icon || [x[3], x[2]].find((n) => ICONS[n])]);
const refused = (name) => ({ ok: false, text: `${name} afviste nøglen.`, fix: 'Adressen er rigtig, men nøglen passer ikke. Kopiér den igen uden mellemrum, eller lav en ny.' });
const wrong = (d) => Object.values(d).some((x) => String(x).toLowerCase().includes('forkert'));

const FLOWS = {
  butik: { title: 'Butikkens grundlag', about: 'Navn, sprog og valuta. Kan altid ændres under Indstillinger.', back: 'indstillinger-alle-butik', steps: [
    { title: 'Navn og adresse', text: 'Det første, kunderne ser.', fields: rows(`company_name|Butikkens navn|t|Aftenlys|Står på forsiden, fakturaer og mails.|!
app_url|Butikkens adresse|t|https://shop.example.com|Fundet ud fra den adresse, du bruger nu.|!`) },
    { title: 'Sprog og valuta', text: 'Bruges, til kunden selv vælger noget andet.', fields: rows(`app_language|Standardsprog|s:Dansk,English|Dansk||
default_currency|Valuta|s:USD,EUR,DKK|USD|Kan ikke skiftes på fakturaer, der er sendt.|
timezone|Tidszone|s:Europe/Copenhagen,UTC|Europe/Copenhagen|Fundet i din browser.|`) },
    { title: 'Gennemse', review: true, done: 'Gem grundlaget' }], preview: (d) => ['Forsiden', d.company_name || 'Butikkens navn', 'Film og serier, uden besvær.', 'Se udvalget'] },
  betaling: { title: 'Betalingsmetode', about: 'Forbind den, prøv den, og slå den til.', back: 'indstillinger-alle-metoder', steps: [
    { title: 'Vælg', text: 'I kan have flere. Kunden vælger selv ved betaling.', pick: 'type', cards: () => cards(PAY) },
    { title: 'Forbind', text: 'Nøglerne gemmes krypteret og vises aldrig igen.', fields: (d) => rows((PAY[d.type] || PAY.stripe)[3]), test: ['Test forbindelsen', (d) => (wrong(d) ? refused(PAY[d.type][0]) : { ok: true, text: PAY[d.type][4] })] },
    { title: 'Hos kunden', text: 'Navnet, kunden ser, når de skal betale.', fields: (d) => rows(`label|Navn ved betaling|t|${{ stripe: 'Kort', btcpay: 'Bitcoin', monero: 'Monero' }[d.type] || (PAY[d.type] || PAY.stripe)[0]}|Skriv det, kunden kender, ikke tjenestens navn.|!`) },
    { title: 'Rigtige penge', text: 'Prøv selv en betaling, før kunderne kan.', pick: 'mode', cards: () => [['test', 'Prøv først', 'Kun personale kan se metoden. Ingen rigtige penge.', 'flask-line'], ['live', 'Tag imod betalinger', 'Alle kunder kan betale, så snart du slår den til.', 'money-dollar-circle-line']] },
    { title: 'Gennemse', review: true, done: (d) => (d.mode === 'live' ? 'Slå til for alle kunder' : 'Slå til for personale') }], preview: (d) => ['Kundens betaling', d.label || (PAY[d.type] || ['Betalingsmetode'])[0], 'Basis, $9 om måneden', 'Betal $9'] },
  mail: { title: 'Mail', about: 'Så fakturaer, invitationer og svar når frem.', back: 'indstillinger-alle-mail', steps: [
    { title: 'Udbyder', text: 'Valget udfylder serveren for dig.', pick: 'type', cards: () => [['gmail', 'Gmail eller Workspace', 'Kræver en app-adgangskode', 'google-line'], ['ms', 'Microsoft 365', 'SMTP skal være tilladt på kontoen', 'microsoft-line'], ['smtp', 'En anden mailserver', 'Webhotel, Postmark, Mailgun og andre', 'server-line']] },
    { title: 'Forbind', text: 'Oplysningerne står hos jeres udbyder under SMTP.', fields: (d) => rows(`mail_host|Mailserver|t|${{ gmail: 'smtp.gmail.com', ms: 'smtp.office365.com' }[d.type] || 'smtp.example.com'}||!
mail_username|Brugernavn|t|butik@example.com||!
mail_password|Adgangskode|p|eksempel|Vises aldrig igen.|!
mail_port|Port|n|587||+
mail_encryption|Kryptering|s:TLS,SSL,Ingen|TLS||+`), test: ['Log ind på serveren', (d) => (wrong(d) ? { ok: false, text: 'Mailserveren afviste adgangskoden.', fix: 'Gmail og Microsoft kræver ofte en særlig app-adgangskode i stedet for den almindelige.' } : { ok: true, text: 'Mailserveren tager imod login med kryptering.' })] },
    { title: 'Afsender', text: 'Hvem mailen kommer fra. Send en prøve til dig selv.', fields: rows(`mail_from_name|Afsenderens navn|t|Aftenlys||!
mail_from_address|Afsenderens adresse|t|butik@example.com|Skal høre til den konto, du lige forbandt.|!
to|Send prøven til|t|dig@example.com||!`), test: ['Send prøvemail', () => ({ ok: true, text: 'Serveren tog imod prøven. Kig i indbakken og i spam, før du går videre.' })] },
    { title: 'Mails til kunder', text: 'De mest brugte. Resten står under Kommunikation, Mails og tekster.', fields: rows(`welcome_mail|Velkommen, når adgangen er klar|b|1||
remind_link|Mind om invitationen efter 2 dage|b|1||
remind_renewal|Mind om en ubetalt fornyelse 3 dage før|b|1||
news_mail|Ugens nyt på serveren|b|||`) },
    { title: 'Gennemse', review: true, done: 'Slå mail til' }], preview: (d) => [`Fra ${d.mail_from_name || 'jeres butik'}`, 'Velkommen indenfor', 'Din adgang er klar. Her er, hvordan du kommer i gang på dit TV.', 'Kom i gang'] },
  discord: { title: 'Discord', about: 'Login, roller, opslag og advarsler, sat op ét sted.', back: 'indstillinger-integrationer', steps: [
    { title: 'Forbind botten', text: 'Lav en bot i Discord Developer Portal, og invitér den til jeres server.', fields: rows('discord_bot_token|Bottens token|p|eksempel|Vises aldrig igen.|!'), test: ['Test botten', (d) => (wrong(d) ? { ok: false, text: 'Discord afviste tokenet.', fix: 'Vælg “Reset Token” under Bot i Developer Portal, og kopiér det nye.' } : { ok: true, text: 'Botten svarer. Den er med i 2 servere.' })] },
    { title: 'Server og kanaler', text: 'Listerne kommer fra botten, så du skal ikke finde ID-numre.', fields: rows(`discord_guild_id|Jeres server|s:Aftenlys,Testserver|Aftenlys||!
announce_channel_id|Nyheder skrives i|s:#nyheder,#generelt|#nyheder||
alert_channel|Advarsler til jer skrives i|s:Ingen,#drift|#drift|Når noget går galt. Samme besked kan også sendes som mail.|
discord_invite_url|Invitationslink til kunder|t|https://discord.gg/eksempel||`) },
    { title: 'Login', text: 'Så kunder kan logge ind med Discord og få deres rolle. Udfyldes kun her; butikkens login bruger det samme.', fields: rows(`discord_client_id|Client ID|t|118200|Samme app som botten, under OAuth2.|!
discord_client_secret|Client Secret|p|eksempel||!
discord_public_key|Offentlig nøgle til kommandoer|t|||+`) },
    { title: 'Regler', text: 'Alt er slået fra, til du vælger det.', fields: rows(`discord_gate_shop|Kun medlemmer kan se butikken|b|||
discord_suspend_leavers|Sæt på pause, når kunden forlader serveren|b|||
discord_grace_hours|Tid til at komme tilbage (timer)|n|48||`) },
    { title: 'Gennemse', review: true, done: 'Slå Discord til' }], preview: (d) => [d.announce_channel_id || '#nyheder', 'Nyt på serveren', 'Nordlys, sæson 2 er klar til i aften.', 'Se mere'] },
  integration: { title: 'Integration', about: 'Forbind et program, Paywarr arbejder sammen med.', back: 'indstillinger-integrationer', steps: [
    { title: 'Vælg', text: 'Du kan have flere af samme slags.', pick: 'type', cards: () => cards(APPS) },
    { title: 'Forbind', text: 'Adressen skal kunne nås fra den computer, Paywarr kører på.', fields: (d) => rows(`name|Navn|t|${(APPS[d.type] || APPS.sonarr)[0]}|Kun til jer selv.|!
url|Adresse|t|http://${d.type || 'sonarr'}:8080|Med http:// eller https:// og port.|!
key|API-nøgle|p|eksempel|I programmet under Settings, General.|!`), test: ['Test forbindelsen', (d) => (wrong(d) ? refused((APPS[d.type] || APPS.sonarr)[0]) : !/^https?:\/\//.test(d.url || '') ? { ok: false, text: 'Adressen mangler http:// eller https://.', fix: 'Skriv hele adressen, for eksempel http://sonarr:8989.' } : { ok: true, text: (APPS[d.type] || APPS.sonarr)[4] })] },
    { title: 'Brug', text: 'Valgene kommer fra testen.', fields: rows(`def|Brug denne som standard|b|1|Produkter kan vælge en anden.|
profile|Kvalitet for nye titler|s:HD-1080p,Ultra-HD|HD-1080p||
products|Bruges af|s:Alle produkter,Kun Familie|Alle produkter||`) },
    { title: 'Gennemse', review: true, done: 'Slå integrationen til' }], preview: (d) => { const a = APPS[d.type]; return ['Forbindelsen', d.name || (a ? a[0] : 'Nyt program'), a ? a[1] : 'Vælg et program for at begynde.', a ? a[2] : 'Integration']; } },
  medie: { title: 'Medieserver', about: 'Serveren, kunderne får adgang til.', back: 'medier-servere', steps: [
    { title: 'Type', text: 'Butikken kan have flere servere af hver slags.', pick: 'type', cards: () => cards(MEDIA, 'server-line') },
    { title: 'Forbindelse', text: 'Paywarr laver og lukker brugere på serveren.', fields: (d) => rows(`name|Navn|t|Stue-serveren|Kun til jer selv.|!
url|Adresse|t|http://${d.type || 'jellyfin'}:8096|Adressen, Paywarr når serveren på.|!
key|Nøgle|p|eksempel||!
public|Adresse til kunderne|t|https://se.example.com|Hvis den er en anden.|+`), test: ['Test serveren', (d) => (wrong(d) ? refused('Serveren') : { ok: true, text: `${(MEDIA[d.type] || MEDIA.jellyfin)[0]} svarer. Fandt 4 biblioteker og 18 brugere.${{ plex: ' Samme forbindelse kontrollerer, hvem serveren er delt med.', silo: ' Samme forbindelse viser, hvad der bliver set.' }[d.type] || ''}` })] },
    { title: 'Biblioteker', text: 'Det, nye kunder kan se. Et produkt kan give mindre eller mere.', fields: rows(`l1|Film|b|1||
l2|Serier|b|1||
l3|Børn|b|||
l4|Musik|b|||
max|Højst så mange kunder|n||Tomt betyder intet maksimum.|+`) },
    { title: 'Gennemse', review: true, done: 'Gem medieserveren' }], preview: (d) => ['Kunden får', d.name || 'Jeres server', [['l1', 'Film'], ['l2', 'Serier'], ['l3', 'Børn'], ['l4', 'Musik']].filter(([k]) => d[k]).map((x) => x[1]).join(', ') || 'Vælg biblioteker for at se dem her.', 'Begynd at se'] },
};
// First start: what a new shop needs, in the order it needs it.
const START = [['butik', 'Butikkens grundlag', 'Navn, sprog og valuta', 'store-2-line'], ['medie', 'Forbind en medieserver', 'Det, kunderne får adgang til', 'server-line'], ['produkt', 'Lav det første produkt', 'Navn, pris og biblioteker', 'price-tag-3-line'], ['betaling', 'Tag imod betaling', 'Stripe, PayPal, Bitcoin og flere', 'bank-card-line'], ['mail', 'Få mail til at virke', 'Fakturaer og invitationer', 'mail-line'], ['discord', 'Forbind Discord', 'Kan vente', 'discord-line', true]];
