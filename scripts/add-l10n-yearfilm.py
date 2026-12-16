#!/usr/bin/env python3
"""
Adds the "Year in review" (automatic yearly film) strings to l10n/{en,de,it}.{json,js} without
touching any other entry (add-only merge, existing translations win).

Run: python3 scripts/add-l10n-yearfilm.py
"""
import json
import os

DE = {
	"Making your film…": "Dein Film wird erstellt…",
	"Year in review": "Jahresrückblick",
	"Your year, made into a film": "Dein Jahr als Film",
	"Your year in review is on": "Dein Jahresrückblick ist an",
	"Chronos can turn your photos and videos of the year into a short film with music by itself, and tell you when it is ready.": "Chronos kann aus deinen Fotos und Videos des Jahres von selbst einen kurzen Film mit Musik machen und dir Bescheid sagen, wenn er fertig ist.",
	"This takes a few minutes. You can leave this page, you get a notification when the film is ready.": "Das dauert ein paar Minuten. Du kannst diese Seite verlassen, du bekommst eine Benachrichtigung, sobald der Film fertig ist.",
	"Progress of your film": "Fortschritt deines Films",
	"Waiting for its turn…": "Wartet auf seinen Platz in der Warteschlange…",
	"Rendering… %s%": "Wird gerendert… %s%",
	"Chronos made your year in review. Watch it, change it or share it.": "Chronos hat deinen Jahresrückblick gemacht. Schau ihn dir an, ändere ihn oder teile ihn.",
	"This server cannot render videos, but you can watch the film in Chronos.": "Dieser Server kann keine Videos rendern, aber du kannst den Film in Chronos ansehen.",
	"Play": "Abspielen",
	"Open preview": "Vorschau öffnen",
	"Open in Files": "In Dateien öffnen",
	"Open the film": "Film öffnen",
	"Try again": "Erneut versuchen",
	"The render failed.": "Das Rendern ist fehlgeschlagen.",
	"Your %s film is waiting for enough photos.": "Dein Film %s wartet auf genug Fotos.",
	"Next film: %s": "Nächster Film: %s",
	"No film this year, as you asked. It continues next year.": "Dieses Jahr kein Film, wie du es wolltest. Nächstes Jahr geht es weiter.",
	"So far %s photos and videos from %s are indexed. A film needs at least %s.": "Bisher sind %s Fotos und Videos aus %s indexiert. Für einen Film braucht es mindestens %s.",
	"Automatic year film is on": "Automatischer Jahresfilm ist an",
	"Automatic year film is off": "Automatischer Jahresfilm ist aus",
	"Make my year film automatically": "Meinen Jahresfilm automatisch machen",
	"Settings": "Einstellungen",
	"Make it on": "Machen am",
	"Month": "Monat",
	"Generate my %s film now": "Meinen Film %s jetzt erstellen",
	"Not this year": "Dieses Jahr nicht",
	"Undo": "Rückgängig",
	"Only your own photos and videos from your indexed folders are used. Nothing leaves this server.": "Es werden nur deine eigenen Fotos und Videos aus deinen indexierten Ordnern verwendet. Nichts verlässt diesen Server.",
	"Making your %s film…": "Dein Film %s entsteht…",
	"Your %s film is ready": "Dein Film %s ist fertig",
	"Your %s film is ready to preview": "Dein Film %s ist als Vorschau bereit",
	"Your %s film could not be made": "Dein Film %s konnte nicht erstellt werden",
	"Your %s film could not be rendered": "Dein Film %s konnte nicht gerendert werden",
	"Open it in Chronos to try again.": "Öffne ihn in Chronos, um es erneut zu versuchen.",
	"Your film is ready": "Dein Film ist fertig",
	"Your film is done": "Dein Film ist durchgelaufen",
	"The film for this year is back on": "Der Film für dieses Jahr ist wieder an",
	"No film this year": "Dieses Jahr kein Film",
	"Your film is being made": "Dein Film wird erstellt",
	"You can make a film once an hour. Please try again later.": "Du kannst einmal pro Stunde einen Film erstellen. Bitte versuche es später noch einmal.",
	"Your year film is still being made.": "Dein Jahresfilm wird noch erstellt.",
	"There are not enough photos from that year yet.": "Aus diesem Jahr gibt es noch nicht genug Fotos.",
	"This year is not possible.": "Dieses Jahr ist nicht möglich.",
	"The film could not be made. Please try again later.": "Der Film konnte nicht erstellt werden. Bitte versuche es später noch einmal.",
	"Make my year in review film automatically": "Meinen Jahresrückblick-Film automatisch erstellen",
	"Once a year Chronos turns your own photos and videos of that year into a film and tells you when it is ready. Nothing leaves this server.": "Einmal im Jahr macht Chronos aus deinen eigenen Fotos und Videos dieses Jahres einen Film und sagt dir Bescheid, wenn er fertig ist. Nichts verlässt diesen Server.",
}

IT = {
	"Making your film…": "Il tuo film è in preparazione…",
	"Year in review": "Riepilogo dell’anno",
	"Your year, made into a film": "Il tuo anno, in un film",
	"Your year in review is on": "Il riepilogo dell’anno è attivo",
	"Chronos can turn your photos and videos of the year into a short film with music by itself, and tell you when it is ready.": "Chronos può trasformare da solo le tue foto e i tuoi video dell’anno in un breve film con musica e avvisarti quando è pronto.",
	"This takes a few minutes. You can leave this page, you get a notification when the film is ready.": "Ci vogliono alcuni minuti. Puoi lasciare questa pagina: riceverai una notifica quando il film sarà pronto.",
	"Progress of your film": "Avanzamento del tuo film",
	"Waiting for its turn…": "In attesa del suo turno…",
	"Rendering… %s%": "Rendering in corso… %s%",
	"Chronos made your year in review. Watch it, change it or share it.": "Chronos ha preparato il tuo riepilogo dell’anno. Guardalo, modificalo o condividilo.",
	"This server cannot render videos, but you can watch the film in Chronos.": "Questo server non può creare video, ma puoi guardare il film in Chronos.",
	"Play": "Riproduci",
	"Open preview": "Apri l’anteprima",
	"Open in Files": "Apri in File",
	"Open the film": "Apri il film",
	"Try again": "Riprova",
	"The render failed.": "Il rendering non è riuscito.",
	"Your %s film is waiting for enough photos.": "Il tuo film %s aspetta di avere abbastanza foto.",
	"Next film: %s": "Prossimo film: %s",
	"No film this year, as you asked. It continues next year.": "Quest’anno nessun film, come hai chiesto. L’anno prossimo si riprende.",
	"So far %s photos and videos from %s are indexed. A film needs at least %s.": "Finora sono indicizzati %s tra foto e video del %s. Per un film ne servono almeno %s.",
	"Automatic year film is on": "Il film dell’anno automatico è attivo",
	"Automatic year film is off": "Il film dell’anno automatico è disattivato",
	"Make my year film automatically": "Crea il film del mio anno in automatico",
	"Settings": "Impostazioni",
	"Make it on": "Crealo il",
	"Month": "Mese",
	"Generate my %s film now": "Crea ora il mio film %s",
	"Not this year": "Non quest’anno",
	"Undo": "Annulla",
	"Only your own photos and videos from your indexed folders are used. Nothing leaves this server.": "Vengono usate solo le tue foto e i tuoi video delle cartelle indicizzate. Nulla lascia questo server.",
	"Making your %s film…": "Il tuo film %s è in preparazione…",
	"Your %s film is ready": "Il tuo film %s è pronto",
	"Your %s film is ready to preview": "Il tuo film %s è pronto per l’anteprima",
	"Your %s film could not be made": "Non è stato possibile creare il tuo film %s",
	"Your %s film could not be rendered": "Non è stato possibile creare il video del tuo film %s",
	"Open it in Chronos to try again.": "Aprilo in Chronos per riprovare.",
	"Your film is ready": "Il tuo film è pronto",
	"Your film is done": "Il tuo film è terminato",
	"The film for this year is back on": "Il film di quest’anno è di nuovo in programma",
	"No film this year": "Quest’anno nessun film",
	"Your film is being made": "Il tuo film è in preparazione",
	"You can make a film once an hour. Please try again later.": "Puoi creare un film una volta all’ora. Riprova più tardi.",
	"Your year film is still being made.": "Il film del tuo anno è ancora in preparazione.",
	"There are not enough photos from that year yet.": "Di quell’anno non ci sono ancora abbastanza foto.",
	"This year is not possible.": "Questo anno non è possibile.",
	"The film could not be made. Please try again later.": "Non è stato possibile creare il film. Riprova più tardi.",
	"Make my year in review film automatically": "Crea in automatico il film del mio anno",
	"Once a year Chronos turns your own photos and videos of that year into a film and tells you when it is ready. Nothing leaves this server.": "Una volta all’anno Chronos trasforma le tue foto e i tuoi video di quell’anno in un film e ti avvisa quando è pronto. Nulla lascia questo server.",
}

# singular -> (plural source, German, Italian)
PLURALS = {
	"You can make one film per hour. Available again in %n minute.": ("You can make one film per hour. Available again in %n minutes.", ("Du kannst einen Film pro Stunde erstellen. Wieder möglich in %n Minute.", "Du kannst einen Film pro Stunde erstellen. Wieder möglich in %n Minuten."), ("Puoi creare un film all’ora. Di nuovo disponibile tra %n minuto.", "Puoi creare un film all’ora. Di nuovo disponibile tra %n minuti.")),
}

ROOT = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'l10n')


def merge(locale: str) -> None:
	path = os.path.join(ROOT, locale + '.json')
	with open(path, encoding='utf-8') as handle:
		data = json.load(handle)
	tr = data['translations']
	tab = locale == 'en'
	for source in DE:
		if source not in tr:
			tr[source] = source if locale == 'en' else (DE if locale == 'de' else IT)[source]
	for singular, (plural, de, it) in PLURALS.items():
		key = f"_{singular}_::_{plural}_"
		if key not in tr:
			tr[key] = [singular, plural] if locale == 'en' else list(de if locale == 'de' else it)
	if not tab:
		data['translations'] = dict(sorted(tr.items()))
	indent = '\t' if tab else 4
	with open(path, 'w', encoding='utf-8') as handle:
		json.dump(data, handle, ensure_ascii=False, indent=indent)
		handle.write('\n')

	pad = '' if tab else '    '
	body = json.dumps(data['translations'], ensure_ascii=False, indent=indent)
	body = body.replace('\n', '\n' + pad)
	plural_form = json.dumps(data['pluralForm'])
	if tab:
		js = 'OC.L10N.register(\n\t"chronos",\n\t' + body + ',\n\t' + plural_form + '\n);\n'
	else:
		js = 'OC.L10N.register(\n    "chronos",\n    ' + body + ',\n' + plural_form + ');\n'
	with open(os.path.join(ROOT, locale + '.js'), 'w', encoding='utf-8') as handle:
		handle.write(js)


if __name__ == '__main__':
	for code in ('en', 'de', 'it'):
		merge(code)
		print('merged', code)
