#!/usr/bin/env python3
"""Adds the strings of "One day" (1.12.0) to l10n/{en,de,it}. Existing entries are kept.

Run: python3 scripts/add-l10n-oneday.py
"""
import json
import os

# source: (German, Italian)
STRINGS = {
	"One day": ("Ein Tag", "Un giorno"),
	"All your years, folded into a single day: every photo at the time on the camera clock.": ("All deine Jahre, zu einem einzigen Tag gefaltet: jedes Foto zu der Uhrzeit, die die Kamera notiert hat.", "Tutti i tuoi anni piegati in un solo giorno: ogni foto all'ora segnata dalla fotocamera."),
	"Winding your clock…": ("Deine Uhr wird aufgezogen …", "Carico il tuo orologio…"),
	"Your clock is still empty": ("Deine Uhr ist noch leer", "Il tuo orologio è ancora vuoto"),
	"A photo needs the time the camera wrote into it. Choose your photo folders on the overview page, then come back.": ("Ein Foto braucht die Uhrzeit, die die Kamera darin gespeichert hat. Wähle deine Fotoordner auf der Übersichtsseite und komm dann wieder.", "Serve l'ora che la fotocamera ha scritto nella foto. Scegli le cartelle delle foto nella panoramica, poi torna qui."),
	"Overview": ("Übersicht", "Panoramica"),
	"Time of day. Arrow keys move by a quarter of an hour.": ("Uhrzeit. Pfeiltasten springen um eine Viertelstunde.", "Ora del giorno. Le frecce spostano di un quarto d'ora."),
	"Photo from %s": ("Foto vom %s", "Foto del %s"),
	"No photo": ("Kein Foto", "Nessuna foto"),
	"of 96 quarter hours of your day have a photo": ("von 96 Viertelstunden deines Tages haben ein Foto", "quarti d'ora su 96 della tua giornata hanno una foto"),
	"Pause": ("Pause", "Pausa"),
	"Play the day": ("Tag abspielen", "Riproduci il giorno"),
	"Another day": ("Ein anderer Tag", "Un altro giorno"),
	"Making the film…": ("Film wird erstellt …", "Creazione del film…"),
	"Film of this day": ("Film dieses Tages", "Film di questo giorno"),
	"You have never taken a photo at this time.": ("Zu dieser Zeit hast du noch nie ein Foto gemacht.", "A quest'ora non hai mai scattato una foto."),
	"Busiest hour": ("Vollste Stunde", "Ora più ricca"),
	"Earliest morning": ("Frühester Morgen", "La mattina più presto"),
	"Latest night": ("Späteste Nacht", "La notte più tarda"),
	"Never photographed": ("Nie fotografiert", "Mai fotografato"),
	"No full hour is missing.": ("Keine volle Stunde fehlt.", "Non manca nessuna ora intera."),
	"Something went wrong.": ("Etwas ist schiefgelaufen.", "Qualcosa è andato storto."),
}

# singular: (plural, [German], [Italian])
PLURALS = {
	"%n photo": ("%n photos", ["%n Foto", "%n Fotos"], ["%n foto", "%n foto"]),
	"from %n year": ("from %n different years", ["aus %n Jahr", "aus %n verschiedenen Jahren"], ["da %n anno", "da %n anni diversi"]),
	"%n photo has no camera time and is not on the clock.": ("%n photos have no camera time and are not on the clock.", ["%n Foto hat keine Aufnahmezeit und steht nicht auf der Uhr.", "%n Fotos haben keine Aufnahmezeit und stehen nicht auf der Uhr."], ["%n foto non ha l'ora di scatto e non è sull'orologio.", "%n foto non hanno l'ora di scatto e non sono sull'orologio."]),
}

ROOT = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'l10n')


def merge(locale: str) -> None:
	path = os.path.join(ROOT, locale + '.json')
	with open(path, encoding='utf-8') as handle:
		raw = handle.read()
	data = json.loads(raw)
	tr = data['translations']
	for source, (de, it) in STRINGS.items():
		tr.setdefault(source, {'en': source, 'de': de, 'it': it}[locale])
	for singular, (plural, de, it) in PLURALS.items():
		tr.setdefault(f"_{singular}_::_{plural}_", {'en': [singular, plural], 'de': de, 'it': it}[locale])
	with open(path, 'w', encoding='utf-8') as handle:
		json.dump(data, handle, ensure_ascii=False, indent=4)
		handle.write('\n')

	body = json.dumps(tr, ensure_ascii=False, indent=4).replace('\n', '\n    ')
	js = 'OC.L10N.register(\n    "chronos",\n    ' + body + ',\n' + json.dumps(data['pluralForm']) + ');\n'
	with open(os.path.join(ROOT, locale + '.js'), 'w', encoding='utf-8') as handle:
		handle.write(js)


if __name__ == '__main__':
	for code in ('en', 'de', 'it'):
		merge(code)
		print('merged', code)
