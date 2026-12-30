// The new structure: every page of today by its key in Map.php ('W.AtRisk' = PaywarrAtRisk), exactly once. check.cjs compares this with the code.
// view: [id, label, [old pages], columns, rows]. A cell "good:Aktiv" is a status word. People, amounts and titles are invented.
const v = (id, label, old = [], cols = [], rows = [], more = {}) => ({ id, label, old, cols, rows, ...more });
const page = (id, label, about, views, more = {}) => ({ id, label, about, views, ...more });
const AREAS = [
  { id: 'overblik', label: 'Overblik', icon: 'dashboard-3-line', pages: [
    page('dashboard', 'Dashboard', '', [v('', '', ['N.Today'])], { screen: 'dashboard' }),
    page('handling', 'Kræver handling', 'Alt, der venter på et menneske, med det mest akutte først.', [v('', '')], { screen: 'inbox', badge: 'inbox' }) ] },
  { id: 'kunder', label: 'Kunder', icon: 'user-3-line', pages: [
    page('kunder', 'Kunder', 'Én liste over alle, der køber hos jer.', [v('alle', 'Alle', ['N.Customers', 'R.UserResource']), v('risiko', 'I risiko', ['W.AtRisk']), v('sent', 'Betaler for sent', [], [], [], { need: 'users.viewAny+invoices.viewAny' })], { screen: 'people', make: 'Ny kunde' }),
    page('abonnementer', 'Abonnementer', 'Det, kunderne har købt, og hvornår det fornyes.', [
      v('alle', 'Alle', ['R.ServiceResource'], ['Kunde', 'Produkt', 'Fornyes', 'Status'], [['Mira Sato', 'Basis', '1. januar', 'good:Aktiv'], ['Elias Novak', 'Familie', '4. januar', 'good:Aktiv'], ['Freja Dahl', 'Basis', '28. december', 'warn:Sat på pause'], ['Noah Lind', 'Basis', '30. januar', 'good:Aktiv'], ['Signe Toft', 'Basis', '–', 'calm:Venter på betaling']]),
      v('opsigelser', 'Opsigelser', ['R.ServiceCancellationResource'], ['Kunde', 'Produkt', 'Stopper', 'Årsag'], [['Ida Holm', 'Basis', '12. januar', 'Ser for lidt'], ['Otto Berg', 'Familie', '20. januar', 'Ikke oplyst']])], { make: 'Nyt abonnement' }),
    page('adgang', 'Adgang', 'Hvem der må komme ind i butikken, og hvor mange pladser der er.', [
      v('oversigt', 'Oversigt', ['N.Access'], ['Vej ind', 'Sådan virker den', 'Venter', 'Status'], [['Alle', 'En konto er nok', '–', 'calm:Lukket'], ['Ansøgning', 'I læser svarene og bestemmer', '2', 'good:Åben'], ['Invitation', 'I sender en kode til en mailadresse', '1', 'good:Åben'], ['Betaling', 'Et produkt eller gebyr åbner døren', '–', 'calm:Ikke i brug'], ['Gratis', 'Personer, I selv lukker ind', '3 aktive', 'good:I brug'], ['Venteliste', 'Når alle pladser er optaget', '0', 'calm:Ikke i brug']]),
      v('ansoegninger', 'Ansøgninger og pladser', ['W.ShopAccess'], ['Ansøger', 'Svar', 'Modtaget', 'Status'], [['Lea Krog', 'Kender Mira', 'i går', 'warn:Venter'], ['Aksel Friis', 'Fandt jer via Discord', 'for 3 dage siden', 'warn:Venter']]),
      v('invitationer', 'Invitationer', ['W.Invitations'], ['Sendt til', 'Abonnement', 'Udløber', 'Status'], [['Noah Lind', 'Basis', 'om 5 dage', 'warn:Ikke brugt'], ['Mira Sato', 'Basis', '–', 'good:Brugt']]),
      v('venteliste', 'Venteliste', ['W.Waitlist'], ['Kunde', 'Produkt', 'Skrevet op', 'Status'], [])], { make: 'Send invitation' }),
    page('gratis', 'Gratis adgang', 'Hvem der ser med uden at betale, og hvem der er gået over til betaling.', [
      v('nu', 'Nu', ['W.Free'], ['Navn', 'Så sidst', 'Slutter', 'Status'], [['Vera Kofoed', 'i går', '–', 'good:Aktiv'], ['Karl Juhl', 'for 26 dage siden', 'om 4 dage', 'warn:Udløber snart']]),
      v('betalt', 'Flyttet til betalt', ['W.Paid'], ['Navn', 'Flyttet', 'Produkt', 'Status'], [['Elias Novak', '3. december', 'Familie', 'good:Har betalt']])], { make: 'Giv gratis adgang' }),
    page('support', 'Support', 'Sager fra kunder. Den, der har ventet længst, står øverst.', [v('aabne', 'Åbne sager', ['R.TicketResource'], ['Emne', 'Kunde', 'Venter siden', 'Status'], [['Skift min mailadresse', 'Mira Sato', '3 dage', 'warn:Venter på jer'], ['Lyden falder ud på TV', 'Otto Berg', '5 timer', 'warn:Venter på jer'], ['Kan jeg få en ekstra bruger?', 'Ida Holm', '1 dag', 'calm:Venter på kunden']]), v('lukkede', 'Lukkede', [], ['Emne', 'Kunde', 'Lukket', 'Status'], [['Hvordan betaler jeg?', 'Noah Lind', '22. december', 'calm:Lukket']], { need: 'tickets.viewAny' })], { make: 'Ny sag' }) ] },
  { id: 'salg', label: 'Salg', icon: 'store-2-line', pages: [
    page('katalog', 'Katalog', 'Det, kunderne kan købe, i den rækkefølge de ser det.', [
      v('studio', 'Catalog Studio', ['N.Catalog'], ['Produkt', 'Kategori', 'Pris', 'Synlig'], [['Basis', 'Medlemskaber', '$9 / md.', 'good:I butikken'], ['Familie', 'Medlemskaber', '$19 / md.', 'good:I butikken'], ['Ekstra ønsker', 'Tilvalg', '$3', 'calm:Skjult']]),
      v('produkter', 'Produkter', ['R.ProductResource'], ['Produkt', 'Leveres af', 'Aktive kunder', 'Status'], [['Basis', 'Stue-serveren', '31', 'good:Klar'], ['Familie', 'Stue-serveren', '11', 'good:Klar']]),
      v('kategorier', 'Kategorier', ['R.CategoryResource'], ['Kategori', 'Adresse', 'Produkter'], [['Medlemskaber', '/products/medlemskaber', '2'], ['Tilvalg', '/products/tilvalg', '1']]),
      v('valg', 'Valgmuligheder', ['R.ConfigOptionResource'], ['Spørgsmål', 'Styrer', 'Produkter'], [['Antal streams', 'Samtidige streams', '2'], ['Ekstra bruger', 'Antal brugere', '1']])], { make: 'Nyt produkt', flow: 'produkt' }),
    page('rabatter', 'Rabatkoder', 'Jeres egne koder og dem, Paywarr laver, med det de har indbragt.', [v('alle', 'Alle koder', ['R.CouponResource', 'W.Codes'], ['Kode', 'Kommer fra', 'Brugt', 'Betalt siden', 'Status'], [['VINTER20', 'Jeres egen', '8', '$214', 'good:Aktiv'], ['TAK-4F2K', 'Jubilæum', '1', '$27', 'good:Aktiv'], ['VEN-MIRA', 'Inviter en ven', '3', '$81', 'good:Aktiv'], ['SORT24', 'Kampagne', '12', '$305', 'calm:Udløbet']])], { make: 'Ny kode' }),
    page('kampagner', 'Kampagner', 'Rabat i en periode: en kode til nye kunder og billigere fornyelse til de gamle.', [v('alle', '', ['W.Campaigns'], ['Kampagne', 'Periode', 'Rabat', 'Status'], [['Vinter', '15. dec. – 5. jan.', '20 %', 'good:Kører nu'], ['Sort fredag', '27.–30. nov.', '30 %', 'calm:Slut']])], { make: 'Ny kampagne' }),
    page('venner', 'Inviter en ven', 'Hvem der bringer flest nye kunder, og hvad de har betalt.', [v('alle', '', ['W.Referrals'], ['Kunde', 'Nye kunder', 'Betaler stadig', 'Vennerne har betalt'], [['Mira Sato', '3', '3', '$81'], ['Otto Berg', '1', '0', '$9']])]),
    page('priser', 'Prisændringer', 'Ny pris med det samme for nye kunder og med varsel for de nuværende.', [v('alle', '', ['W.Prices'], ['Produkt', 'Fra', 'Til', 'Gælder nuværende fra'], [['Familie', '$17', '$19', '1. februar']])], { make: 'Ny pris' }) ] },
  { id: 'oekonomi', label: 'Økonomi', icon: 'wallet-3-line', pages: [
    page('overblik', 'Overblik', '', [v('', '', ['N.Money'])], { screen: 'money' }),
    page('fakturaer', 'Fakturaer', 'Alt, der er sendt til kunderne.', [v('alle', 'Alle', ['R.InvoiceResource'], ['Nummer', 'Kunde', 'Forfalder', 'Beløb', 'Status'], [['2026-118', 'Freja Dahl', '20. november', '$9', 'bad:40 dage for sent'], ['2026-131', 'Mira Sato', '18. december', '$9', 'warn:12 dage for sent'], ['2026-134', 'Elias Novak', '4. januar', '$19', 'calm:Afventer'], ['2026-129', 'Ida Holm', '12. december', '$9', 'good:Betalt']])], { make: 'Ny faktura' }),
    page('betalinger', 'Betalinger', 'Penge ind og ud, og hvad der skete med hver betaling.', [v('alle', '', ['R.InvoiceTransactionResource'], ['Kunde', 'Metode', 'Beløb', 'Modtaget', 'Status'], [['Ida Holm', 'Stripe', '$9', '12. december', 'good:Krediteret'], ['Otto Berg', 'BTCPay Server', '$19', '11. december', 'warn:Venter på bekræftelse']])]),
    page('ordrer', 'Ordrer', 'Hvad der blev bestilt, og af hvem.', [v('alle', '', ['R.OrderResource'], ['Ordre', 'Kunde', 'Indhold', 'Oprettet'], [['#59', 'Signe Toft', 'Basis', 'i dag'], ['#58', 'Noah Lind', 'Basis', 'i dag'], ['#57', 'Elias Novak', 'Familie', '3. december']])], { make: 'Ny ordre' }),
    page('kreditnotaer', 'Kreditnotaer', 'Rettelser til fakturaer, der allerede er sendt.', [v('alle', '', ['R.AdjustmentNoteResource'], ['Nummer', 'Faktura', 'Beløb', 'Status'], [])]) ] },
  { id: 'medier', label: 'Medier', icon: 'film-line', pages: [
    page('servere', 'Servere', 'Serverne, kunderne ser fra: svarer de, er der plads, og hvad giver de adgang til?', [v('status', 'Status', ['W.Status', 'R.ServerResource']),
      v('kapacitet', 'Kapacitet', ['W.Capacity'], ['Server', 'I brug', 'Maksimum', 'Salget'], [['Stue-serveren', '24', '50', 'good:Åbent'], ['Plex-serveren', '12', 'Intet maksimum', 'good:Åbent'], ['Silo-serveren', '6', '20', 'good:Åbent']]),
      v('biblioteker', 'Biblioteker', ['W.Libraries'], ['Produkt', 'Server', 'Biblioteker'], [['Basis', 'Stue-serveren', 'Film, Serier'], ['Familie', 'Stue-serveren', 'Film, Serier, Børn, Musik']])], { screen: 'servers', make: 'Ny medieserver', flow: 'medie' }),
    page('konti', 'Konti', 'Kundernes brugere på serverne, og dem uden et abonnement.', [
      v('opsaetning', 'Kundernes konti', ['W.Customers'], ['Kunde', 'Abonnement', 'På serveren', 'Status'], [['Mira Sato', 'Basis', 'mira', 'good:Klar'], ['Noah Lind', 'Basis', 'Ikke oprettet', 'warn:Invitation ikke brugt'], ['Elias Novak', 'Familie', 'elias', 'good:Klar']]),
      v('brugere', 'Alle serverbrugere', ['W.Users'], ['Bruger', 'Server', 'Hører til', 'Status'], [['mira', 'Stue-serveren', 'Mira Sato', 'good:Tilknyttet'], ['gammel-tv', 'Stue-serveren', '–', 'warn:Uden abonnement']]),
      v('plex', 'Plex-delinger', ['W.Plex'], ['Delt med', 'Server', 'Abonnement', 'Status'], [['otto', 'Plex-serveren', 'Familie', 'good:Passer'], ['ukendt', 'Plex-serveren', '–', 'warn:Uden abonnement']], { from: ['plex'] })]),
    page('streams', 'Streams og deling', 'Hvem der ser mere på én gang, end produktet giver ret til.', [v('alle', '', ['W.Sharing'], ['Kunde', 'Hvad skete der', 'Hvornår', 'Resultat'], [['Otto Berg', '3 streams, må have 2', 'i går', 'warn:Stream stoppet']], { from: ['tracearr'] })]),
    page('drift', 'Mediedrift', 'Fra ønske til film på serveren: hvor sidder det fast?', [v('alle', '', ['W.MediaOperations'], ['Titel', 'Ønsket af', 'Trin', 'Status'], [['En rolig aften', 'Mira Sato', 'Leder efter udgave', 'warn:Kræver et menneske'], ['Nordlys, sæson 2', 'Ida Holm', 'Henter', 'good:På vej']], { from: ['seerr', 'sonarr', 'radarr', 'prowlarr'] })]),
    page('oensker', 'Mest ønsket', 'Titler, der ikke er på serveren endnu.', [v('alle', '', ['W.Wishes'], ['Titel', 'Type', 'Ønsket af'], [['Kysten', 'Film', '6 kunder'], ['Under isen', 'Serie', '4 kunder']], { from: ['seerr'] })]) ] },
  { id: 'kommunikation', label: 'Kommunikation', icon: 'megaphone-line', pages: [
    page('beskeder', 'Beskeder', 'Skriv til alle eller nogle, og se hvad der er sendt.', [
      v('skriv', 'Skriv', ['W.Messages'], ['Besked', 'Til', 'Sendt', 'Kanaler'], [['Vedligehold på søndag', 'Alle aktive', '14. december', 'Mail, Discord']]),
      v('sendt', 'Sendte mails', ['W.MailSent'], ['Mail', 'Til', 'Sendt', 'Status'], [['Fornyes snart', 'Mira Sato', 'i går', 'good:Sendt'], ['Velkommen', 'Noah Lind', 'i dag', 'good:Sendt']]),
      v('modtagere', 'Modtagere', ['W.MailRecipients'], ['Kunde', 'Får', 'Har frameldt'], [['Mira Sato', 'Alt', '–'], ['Otto Berg', 'Kun det nødvendige', 'Nyheder']])], { make: 'Skriv besked' }),
    page('tekster', 'Mails og tekster', 'Hvad systemet selv skriver, hvornår det sendes, og hvordan det ser ud.', [
      v('automatiske', 'Automatiske mails', ['W.Mails'], ['Mail', 'Sendes', 'Sendt, 30 dage', 'Status'], [['Velkommen', 'Når abonnementet åbner', '4', 'good:Til'], ['Fornyes snart', '3 dage før, hvis fakturaen er ubetalt', '11', 'good:Til'], ['Kom tilbage', '30 dage efter opsigelse', '0', 'calm:Fra']]),
      v('notifikationer', 'Notifikationer', ['R.NotificationTemplateResource'], ['Tekst', 'Sendes', 'Kilde', 'Status'], [['Ny faktura', '7 dage før fornyelse', 'Paymenter', 'good:Til'], ['Betaling modtaget', 'Ved betaling', 'Paymenter', 'good:Til']]),
      v('design', 'Design', ['W.MailDesign'], ['Del', 'Nu'], [['Toppen af mailen', 'Butikkens logo'], ['Farve på knapper', 'Følger designet'], ['Linjen nederst', 'Kontakt og framelding']])]),
    page('nyheder', 'Nyheder', 'Det, kunderne kan læse under “Nyt”.', [v('alle', '', ['W.WhatsNew'], ['Nyhed', 'Udgivet', 'Læst af'], [['Ny app til Apple TV', '10. december', '23 kunder']])], { make: 'Skriv nyhed' }),
    page('status', 'Statusside', 'Hvad kunderne ser, når noget er nede eller planlagt.', [v('alle', '', ['W.Notices'], ['Besked', 'Periode', 'Lavet af', 'Status'], [['Vedligehold på søndag', '3. januar kl. 2–4', 'Jer', 'calm:Planlagt']])], { make: 'Ny besked' }),
    page('hjaelp', 'Hjælpeside', 'Svarene, kunderne selv kan finde.', [v('alle', '', ['W.Help'], ['Artikel', 'Emne', 'Status'], [['Kom i gang på dit TV', 'Apps', 'good:Udgivet'], ['Sådan betaler du', 'Betaling', 'good:Udgivet'], ['Når billedet hakker', 'Problemer', 'calm:Kladde']])], { make: 'Ny artikel' }) ] },
  { id: 'oplevelse', label: 'Oplevelse', icon: 'sparkling-2-line', pages: [
    page('design', 'Theme Studio', 'Butikkens design, i en kladde indtil I udgiver det.', [v('', '', ['S.ThemeStudio'], ['Design', 'Ændret', 'Status'], [['Paywarr Default', 'i dag', 'good:Udgivet'], ['Nova', '20. december', 'calm:Kladde']])], { make: 'Åbn Theme Studio' }),
    page('saesoner', 'Sæsoner', 'Effekter, der skifter med årstiden.', [v('alle', '', ['E.Effects'], ['Effekt', 'Periode', 'Status'], [['Nytår', '31. dec. – 1. jan.', 'calm:Planlagt'], ['Vinter', '2. jan. – 6. feb.', 'calm:Planlagt']])]),
    page('jul', 'Julekalender', 'Låger, gaver og vindere på ét sted.', [v('kalender', 'Kalender', ['E.Calendar'], ['Låge', 'Åbnet af', 'Vundet'], [['24', '31 kunder', '6'], ['23', '29 kunder', '5']]), v('gaver', 'Gaver', ['E.Rewards'], ['Gave', 'Chance', 'Tilbage'], [['10 % på næste faktura', '1 af 8', '12'], ['En gratis måned', '1 af 60', '1']]), v('vindere', 'Vindere', ['E.Winners'], ['Kunde', 'Gave', 'Låge', 'Status'], [['Ida Holm', '10 % på næste faktura', '24', 'good:Brugt']])]),
    page('film', 'Filmaftener', 'Se sammen: tid, titel og hvem der kommer.', [v('alle', '', ['W.Parties'], ['Film', 'Hvornår', 'Kommer'], [['En rolig aften', '9. januar kl. 20', '7']])], { make: 'Ny filmaften' }),
    page('udfordringer', 'Udfordringer', 'Små mål med en præmie.', [v('alle', '', ['W.Challenges'], ['Udfordring', 'Slutter', 'Med', 'Status'], [['Fem film i januar', '31. januar', '12', 'good:Åben']])], { make: 'Ny udfordring' }),
    page('kort', 'Kort og afstemninger', 'Det lille ekstra på kundens forside.', [v('kort', 'Eventkort', ['E.EventCards'], ['Kort', 'Vises', 'Status'], [['Godt nytår', '31. dec. – 2. jan.', 'calm:Planlagt']]), v('stemmer', 'Afstemninger', ['E.Votes'], ['Spørgsmål', 'Stemmer', 'Slutter'], [['Hvad skal vi se i januar?', '19', '5. januar']])], { make: 'Ny' }) ] },
  { id: 'indsigt', label: 'Indsigt', icon: 'line-chart-line', pages: [
    page('butik', 'Butikken', 'Indtægt, kunder og frafald over tid.', [v('alle', '', ['W.Insights'], ['Tal', 'Denne måned', 'Sidste måned'], [['Fast indtægt om måneden', '$488', '$470'], ['Nye kunder', '4', '6'], ['Opsagt', '2', '1']])]),
    page('rapporter', 'Månedsrapporter', 'Én rapport for hver måned, lavet den første.', [v('alle', '', ['W.Reports'], ['Måned', 'Modtaget', 'Status'], [['December 2026', '$398', 'calm:Indtil nu'], ['November 2026', '$427', 'good:Færdig']])]),
    page('afspilning', 'Afspilning', 'Hvad der bliver set. Tal, kilden ikke har, står som ukendt.', [v('kunder', 'Kunder', ['T.Customers'], ['Kunde', 'Timer, 30 dage', 'Så sidst'], [['Mira Sato', '21', 'i går'], ['Freja Dahl', 'Ukendt', 'Ukendt']], { from: ['tracearr', 'silo'] }), v('servere', 'Servere', ['T.Servers'], ['Server', 'Timer, 30 dage', 'Aktive kunder'], [['Stue-serveren', '512', '19'], ['Plex-serveren', '301', '9'], ['Silo-serveren', '88', '5']], { from: ['tracearr', 'silo'] }), v('tendenser', 'Tendenser', ['T.Trends'], ['Titel', 'Type', 'Afspilninger'], [['Nordlys', 'Serie', '44'], ['Kaptajnens hus', 'Film', '17']], { from: ['tracearr', 'silo'] })]),
    page('tilfredshed', 'Tilfredshed', 'Hvad kunderne svarer, og hvorfor de stopper.', [v('alle', '', ['W.Satisfaction'], ['Kunde', 'Svar', 'Kommentar'], [['Ida Holm', '9 af 10', 'Nemt at bruge'], ['Otto Berg', '6 af 10', 'Savner flere serier']])]) ] },
  { id: 'indstillinger', label: 'Indstillinger', icon: 'equalizer-line', low: true, pages: [
    page('alle', 'Alle indstillinger', '', [v('', '', ['N.Setup', 'W.Settings'])], { screen: 'settings' }),
    page('integrationer', 'Integrationer', 'Alt, Paywarr er forbundet med, og hvordan det går.', [v('', '', ['N.Integrations'])], { screen: 'integrations' }),
    page('personale', 'Personale', 'Hvem der kan logge ind her, og hvad de må.', [v('konti', 'Personer', [], ['Navn', 'Rolle', 'Totrinslogin', 'Sidst inde'], [['Dig', 'Ejer', 'good:Til', 'nu'], ['Dag Desk', 'Support', 'warn:Fra', 'i går']], { need: 'roles.viewAny' }), v('roller', 'Roller', ['R.RoleResource'], ['Rolle', 'Må', 'Personer'], [['Ejer', 'Alt', '1'], ['Support', 'Kunder og sager', '1']])], { make: 'Ny person' }),
    page('api', 'API og login', 'Nøgler til andre programmer, og programmer der bruger butikkens login.', [v('noegler', 'API-nøgler', ['R.ApiResource'], ['Navn', 'Må', 'Sidst brugt'], [['Regnskab', 'Læse fakturaer', 'i går']]), v('klienter', 'Login-klienter', ['R.OauthClientResource'], ['Program', 'Adresse', 'Status'], [])], { make: 'Ny nøgle' }),
    page('felter', 'Kundefelter', 'Ekstra oplysninger, I beder kunderne om.', [v('alle', '', ['R.CustomPropertyResource'], ['Felt', 'Type', 'Påkrævet'], [['Telefon', 'Tekst', 'Nej'], ['Land', 'Liste', 'Ja']])], { make: 'Nyt felt' }),
    page('udvidelser', 'Udvidelser', 'Moduler, der er installeret. Sider fra andre udvidelser vises i det område, de selv vælger, og ellers her.', [v('alle', '', ['R.ExtensionResource'], ['Udvidelse', 'Hvad den gør', 'Status'], [['Paywarr Stats', 'Afspilning pr. kunde', 'good:Til'], ['Paywarr Seasons', 'Sæsoner og julekalender', 'good:Til'], ['Affiliates', 'Partnere, der tjener på nye kunder', 'calm:Fra']])], { make: 'Installer' }) ] },
  { id: 'system', label: 'System', icon: 'pulse-line', low: true, pages: [
    page('sundhed', 'Sundhed', '', [v('samlet', 'Samlet', ['W.Checks']), v('job', 'Planlagte job', ['C.CronStats'], ['Job', 'Sidst kørt', 'Næste', 'Status'], [['Fakturaer og fornyelser', 'i nat kl. 00.00', 'i nat', 'good:Færdig'], ['Paywarrs timekørsel', 'for 12 min. siden', 'om 48 min.', 'good:Færdig']]), v('fejlede', 'Fejlede job', ['R.FailedJobResource'], ['Job', 'Fejlede', 'Grund'], [])], { screen: 'health', badge: 'health' }),
    page('logs', 'Logs', 'Hvad der er sket, og hvem der gjorde det.', [v('aendringer', 'Ændringer', ['R.AuditResource'], ['Hvem', 'Hvad', 'Hvornår'], [['Dig', 'Ændrede prisen på Familie', 'i går'], ['Systemet', 'Lavede faktura 2026-134', 'i går']]), v('mail', 'Mail', ['R.EmailLogResource'], ['Emne', 'Til', 'Status'], [['Fornyes snart', 'Mira Sato', 'good:Sendt']]), v('fejl', 'Fejl', ['R.ErrorLogResource'], ['Fejl', 'Hvornår', 'Antal'], []), v('http', 'HTTP', ['R.HttpLogResource'], ['Kald', 'Svar', 'Hvornår'], [])]),
    page('opdateringer', 'Opdateringer', 'Hvad der kører, og om der er noget nyere.', [v('alle', '', ['W.Updates'], ['Program', 'Installeret', 'Nyeste', 'Status'], [['Paywarr', '2.30.0', '2.30.0', 'good:Opdateret'], ['Paymenter', '1.6.2', '1.6.2', 'good:Følger med Paywarr'], ['Paywarr Stats', '1.28.0', 'Ukendt', 'calm:Kunne ikke spørges']])]),
    page('backup', 'Backup', 'Paywarrs egne data i én fil. Databasen og uploadede filer skal sikkerhedskopieres for sig.', [v('alle', '', ['W.Backup'], ['Del', 'Dækket af filen', 'Sidst kendt'], [['Paywarrs data', 'good:Ja', '12. december'], ['Hele databasen', 'warn:Nej', 'Ukendt'], ['Uploadede filer', 'warn:Nej', 'Ukendt']])], { make: 'Hent backup' }),
    page('om', 'Om', 'Versioner, licenser og ophav.', [v('alle', '', ['N.About'], ['Program', 'Licens'], [['Paywarr', 'Se licensfilen'], ['Paymenter', 'MIT']])]) ] },
];

// Settings: key | label | kind (t text, n number, b switch, s:a,b choice, p secret, f picture, l long text) | value. All of Paymenter's and Paywarr's, once.
const GROUPS = [
  ['butik', 'Butikken', 'store-2-line', 'Navn, sprog og det, besøgende ser.', `company_name|Butikkens navn|t|Aftenlys
app_url|Butikkens adresse|t|https://shop.example.com
timezone|Tidszone|s:Europe/Copenhagen,UTC|Europe/Copenhagen
app_language|Standardsprog|s:Dansk,English|Dansk
allowed_languages|Sprog, kunderne kan vælge|t|Dansk, English
logo|Logo til lys baggrund|f|
logo_dark|Logo til mørk baggrund|f|
favicon|Ikon i browserens fane|f|
app_icon|Ikon på telefonens hjemmeskærm|f|
theme|Design|s:Paywarr Default,Meridian,Nova,Ember,Jade,Crimson|Paywarr Default
tos|Link til handelsbetingelser|t|
showcase|Vis udvalget til besøgende|b|1
coming_soon|Vis “På vej” til besøgende|b|0`],
  ['metoder', 'Betalingsmetoder', 'bank-card-line', 'Hvordan kunderne kan betale. Hver metode sættes op trin for trin.', '', { old: ['R.GatewayResource'], list: 'gateways' }],
  ['faktura', 'Fakturaer og kredit', 'bill-line', 'Numre, udseende og kundernes saldo.', `bill_to_text|Tekst med jeres oplysninger|l|Aftenlys
invoice_number_format|Fakturanummerets form|t|{year}-{number}
invoice_number|Næste fakturanummer|n|135
invoice_number_padding|Mindste antal cifre i fakturanummeret|n|3
invoice_proforma|Brug proformafakturaer|b|0
immutable_invoices_enabled|Sendte fakturaer kan ikke ændres|b|1
invoice_snapshot|Gem kundens oplysninger på fakturaen|b|1
notes_client_visible|Kunderne kan se kreditnotaer|b|1
credit_note_number_format|Kreditnotanummerets form|t|K{year}-{number}
credit_note_number|Næste kreditnotanummer|n|1
credit_note_number_padding|Mindste antal cifre i kreditnotanummeret|n|3
credits_enabled|Kunderne kan have en saldo|b|1
credits_minimum_deposit|Mindste indbetaling|n|5
credits_maximum_deposit|Største indbetaling|n|100
credits_maximum_credit|Største saldo|n|300
credits_auto_use|Brug saldoen automatisk|b|1
credits_on_downgrade|Giv saldo ved skift til et billigere produkt|b|1
refund_action|Når en faktura betales helt tilbage|s:Stop abonnementet,Gør ingenting|Stop abonnementet`],
  ['valuta', 'Valuta', 'money-dollar-circle-line', 'De valutaer, I sælger i.', `default_currency|Standardvaluta|s:USD,EUR,DKK|USD`, { old: ['R.CurrencyResource'], table: [['Valuta', 'Vises som'], [['USD', '$9.00'], ['EUR', '9,00 €']]] }],
  ['moms', 'Moms', 'percent-line', 'Satser efter land, og om priserne er med moms.', `tax_enabled|Beregn moms|b|0
tax_type|Priserne er|s:Med moms,Uden moms|Med moms`, { old: ['R.TaxRateResource'], table: [['Land', 'Navn', 'Sats'], [['Danmark', 'Moms', '25 %']]] }],
  ['mail', 'Mail', 'mail-line', 'Hvordan butikken sender mail, og hvem den kommer fra.', `mail_disable|Slå al mail fra|b|0
mail_host|Mailserver|t|smtp.example.com
mail_port|Port|n|587
mail_encryption|Kryptering|s:TLS,SSL,Ingen|TLS
mail_username|Brugernavn|t|butik@example.com
mail_password|Adgangskode|p|gemt
mail_from_address|Afsenderens adresse|t|butik@example.com
mail_from_name|Afsenderens navn|t|Aftenlys
mail_header|Paymenters sidehoved|l|
mail_footer|Paymenters sidefod|l|
mail_css|Paymenters mail-CSS|l|
welcome_mail|Send Paywarrs velkomstmail|b|1
welcome_text|Jeres egne ord i velkomstmailen|l|`, { flow: ['mail', 'Sæt mail op trin for trin'] }],
  ['paamindelser', 'Påmindelser', 'alarm-line', 'Alle mails, der sendes af sig selv, i den rækkefølge kunden får dem.', `remind_link|Mind om invitationen efter 2 dage|b|1
remind_trial|Mind om, at prøvetiden slutter om 2 dage|b|1
cart_reminder_hours|Ubetalt ordre: første påmindelse efter (timer)|n|24
cart_reminder_again_hours|Ubetalt ordre: anden påmindelse efter (timer)|n|72
cronjob_invoice|Send fakturaen før forfald (dage)|n|7
cronjob_invoice_reminder|Paymenters påmindelse før forfald (dage)|n|
remind_renewal|Paywarrs påmindelse 3 dage før, hvis fakturaen er ubetalt|b|1
new_episodes|Nye afsnit af det, kunden følger|b|1
news_day|Ugens nyt på serveren|s:Fra,Fredag,Søndag|Fredag
news_mail|Send også ugens nyt som mail|b|0
survey|Spørg, om kunden er tilfreds|b|1`],
  ['abonnement', 'Abonnementer og ønsker', 'repeat-line', 'Hvad der sker ved manglende betaling, pauser og ønsker.', `cronjob_order_cancel|Annuller en ubetalt ordre efter (dage)|n|7
cronjob_order_suspend|Sæt på pause, når fakturaen er forfalden (dage)|n|2
cronjob_order_terminate|Slet adgangen, når fakturaen er forfalden (dage)|n|14
pause_per_year|Kunden må holde pause (gange om året)|n|2
pause_max_days|Længste pause (dage)|n|60
streams_over_limit|For mange streams på én gang|s:Stop den nyeste,Skriv til kunden,Gør ingenting|Stop den nyeste
requests_page_for|Hvem må ønske titler?|s:Kunder med ønsker,Alle aktive|Kunder med ønsker
more_requests_url|Link til køb af flere ønsker|t|
request_refund_days|Giv ubrugte ønsker tilbage efter (dage)|n|30`],
  ['loyalitet', 'Loyalitet', 'heart-line', 'Belønninger til kunder, der bliver eller kommer igen.', `referral_percent|Inviter en ven: rabat på vennens første måned (%)|n|20
referral_products|Inviter en ven: gælder produkterne|t|Basis, Familie
referral_reward_months|Inviter en ven: gratis måneder, når vennen har betalt|n|1
friend_pass|Vennekort|b|0
winback_days|Kom tilbage: send en kode efter (dage)|n|30
winback_percent|Kom tilbage: rabat på første måned (%)|n|25
winback_valid_days|Kom tilbage: koden gælder (dage)|n|14
anniversary_months|Jubilæum hver (måneder)|n|12
anniversary_reward|Jubilæumsgave|s:Ekstra dage,Rabat|Ekstra dage
anniversary_amount|Jubilæum: antal dage eller procent|n|7`],
  ['support', 'Support', 'customer-service-2-line', 'Sager, afdelinger og svar på mail.', `tickets_disabled|Slå sager fra|b|0
ticket_departments|Afdelinger|t|Support, Betaling
report_department|Problemer med en titel går til|s:Support,Betaling|Support
ticket_client_closing_disabled|Kunden kan ikke selv lukke en sag|b|0
cronjob_close_ticket|Luk en sag uden svar efter (dage)|n|7
ticket_mail_piping|Kunder kan svare på mailen|b|0
ticket_mail_host|Indbakke: server|t|
ticket_mail_port|Indbakke: port|n|993
ticket_mail_email|Indbakke: adresse|t|
ticket_mail_password|Indbakke: adgangskode|p|`],
  ['login', 'Login og sikkerhed', 'lock-line', 'Hvem der kan oprette en konto, og hvordan de logger ind.', `registration_disabled|Luk for nye konti|b|0
mail_must_verify|Mailadressen skal bekræftes før køb|b|1
captcha|Beskyttelse mod robotter|s:Fra,Turnstile,hCaptcha,reCAPTCHA|Turnstile
captcha_site_key|Robotbeskyttelse: offentlig nøgle|t|0x4AAA
captcha_secret|Robotbeskyttelse: hemmelig nøgle|p|gemt
session_validation|Log ud, hvis forbindelsen skifter|b|0
trusted_proxies|Betroede proxyer|t|10.0.0.0/8
oauth_google|Log ind med Google|b|0
oauth_google_client_id|Google: Client ID|t|
oauth_google_client_secret|Google: Client Secret|p|
oauth_github|Log ind med GitHub|b|0
oauth_github_client_id|GitHub: Client ID|t|
oauth_github_client_secret|GitHub: Client Secret|p|
oauth_discord|Log ind med Discord|b|1
oauth_discord_client_id|Discord-login: Client ID|t|118200
oauth_discord_client_secret|Discord-login: Client Secret|p|gemt`],
  ['discord', 'Discord', 'discord-line', 'Reglerne. Botten og kanalerne er forbundet under Integrationer.', `discord_gate_shop|Kun medlemmer af jeres Discord kan se butikken|b|0
discord_suspend_leavers|Sæt på pause, når kunden forlader Discord|b|0
discord_grace_hours|Tid til at komme tilbage (timer)|n|48`, { flow: ['discord', 'Åbn Discord-opsætningen'] }],
  ['drift', 'Advarsler og oprydning', 'notification-3-line', 'Hvem der får besked, når noget går galt, og hvad der ryddes op.', `cronjob_time|Daglig kørsel kl.|t|00:00
cleanup_disable_days|Slå brugere uden abonnement fra efter (dage)|n|30
cleanup_delete_days|Slet dem efter yderligere (dage)|n|
cronjob_delete_email_logs|Slet maillog ældre end (dage)|n|90
system_email_address|Systemets mailadresse|t|drift@example.com`],
  ['avanceret', 'Avanceret', 'tools-line', 'Sjældent brugt. Lad dem være, hvis du er i tvivl.', `pagination|Rækker pr. side|n|25
gravatar_default|Billede for personer uden eget|s:Forbogstaver,Mønster|Forbogstaver
debug|Fejlsøgning (kun kortvarigt)|b|0`],
].map(([id, label, icon, about, rows, more = {}]) => ({ id, label, icon, about, ...more, fields: rows ? rows.split('\n').map((r) => { const [key, name, kind, value = ''] = r.split('|'); return { key, name, kind, value }; }) : [] }));

// Words people search for that are in neither today's nor the new name, and a line of help where two settings are easily confused.
const WORDS = { mail_host: 'smtp', mail_port: 'smtp', mail_username: 'smtp login', mail_password: 'smtp kode password', mail_from_address: 'smtp from', tos: 'vilkår betingelser terms', tax_enabled: 'vat', tax_type: 'vat inkl ekskl', debug: 'debug', timezone: 'klokken', captcha: 'robot spam', theme: 'tema skabelon', company_name: 'firmanavn', cronjob_time: 'cron', ticket_mail_host: 'imap', trusted_proxies: 'proxy cloudflare ip' };
const HELP = { oauth_discord_client_id: 'Samme app som under Integrationer, Discord. Guiden udfylder begge steder.', oauth_discord_client_secret: 'Udfyldes af Discord-guiden.', theme: 'Farver, skrift og bevægelse i designet vælges i Theme Studio.', debug: 'Kan vise hemmelige oplysninger til besøgende, så længe det er slået til.' };
