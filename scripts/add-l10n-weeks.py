#!/usr/bin/env python3
"""Adds the strings of "Life in weeks" (1.11.0) to l10n/{en,de,it}. Existing entries are kept.

Run: python3 scripts/add-l10n-weeks.py
"""
import json
import os

# source: (German, Italian)
STRINGS = {
	"Life in weeks": ("Leben in Wochen", "La vita in settimane"),
	"Every week is one tile, in the colour of its best photo.": ("Jede Woche ist eine Kachel, in der Farbe ihres besten Fotos.", "Ogni settimana è una tessera, del colore della sua foto migliore."),
	"Your birth date": ("Dein Geburtsdatum", "La tua data di nascita"),
	"Save": ("Speichern", "Salva"),
	"One row is one year of your life. Only you can see this date.": ("Eine Zeile ist ein Lebensjahr. Nur du siehst dieses Datum.", "Ogni riga è un anno della tua vita. Solo tu vedi questa data."),
	"Optional. Without it, one row is one calendar year.": ("Freiwillig. Ohne Datum ist eine Zeile ein Kalenderjahr.", "Facoltativa. Senza, ogni riga è un anno solare."),
	"Reading your weeks…": ("Deine Wochen werden gelesen …", "Lettura delle tue settimane…"),
	"Weeks with photos": ("Wochen mit Fotos", "Settimane con foto"),
	"of %s": ("von %s", "su %s"),
	"Fullest week": ("Vollste Woche", "Settimana più ricca"),
	"Longest silence": ("Längste Stille", "Silenzio più lungo"),
	"Next capsule": ("Nächste Kapsel", "Prossima capsula"),
	"This week": ("Diese Woche", "Questa settimana"),
	"Your weeks as a grid. Arrow keys move by week and year.": ("Deine Wochen als Raster. Pfeiltasten wechseln Woche und Jahr.", "Le tue settimane in griglia. Le frecce spostano di settimana e di anno."),
	"Photos": ("Fotos", "Foto"),
	"No photos": ("Keine Fotos", "Nessuna foto"),
	"Time capsule": ("Zeitkapsel", "Capsula del tempo"),
	"Still to come": ("Kommt noch", "Ancora da venire"),
	"Download as poster": ("Als Poster herunterladen", "Scarica come poster"),
	"Previous week": ("Vorige Woche", "Settimana precedente"),
	"Next week": ("Nächste Woche", "Settimana successiva"),
	"Time capsule “%s” opened %s": ("Zeitkapsel „%s“, geöffnet am %s", "Capsula del tempo “%s”, aperta il %s"),
	"Time capsule “%s” opens %s": ("Zeitkapsel „%s“ öffnet sich am %s", "La capsula del tempo “%s” si apre il %s"),
	"Photo from %s": ("Foto vom %s", "Foto del %s"),
	"Making the film…": ("Film wird erstellt …", "Creazione del film…"),
	"Film of this week": ("Film dieser Woche", "Film di questa settimana"),
	"Seal a capsule that opens this week": ("Kapsel versiegeln, die in dieser Woche aufgeht", "Sigilla una capsula che si apre in questa settimana"),
	"No photos from this week.": ("Keine Fotos aus dieser Woche.", "Nessuna foto di questa settimana."),
	"Age %s, week %s": ("Alter %s, Woche %s", "Età %s, settimana %s"),
	"%s, week %s": ("%s, Woche %s", "%s, settimana %s"),
	"There are no photos in your index yet. Choose your photo folders on the overview page.": ("Dein Index enthält noch keine Fotos. Wähle deine Fotoordner auf der Übersichtsseite.", "Il tuo indice non contiene ancora foto. Scegli le cartelle delle foto nella panoramica."),
	"Week not found": ("Woche nicht gefunden", "Settimana non trovata"),
	"Please enter a valid birth date": ("Bitte gib ein gültiges Geburtsdatum ein", "Inserisci una data di nascita valida"),
}

# singular: (plural, [German], [Italian])
PLURALS = {
	"%n photo": ("%n photos", ["%n Foto", "%n Fotos"], ["%n foto", "%n foto"]),
	"%n week": ("%n weeks", ["%n Woche", "%n Wochen"], ["%n settimana", "%n settimane"]),
	"in %n week": ("in %n weeks", ["in %n Woche", "in %n Wochen"], ["tra %n settimana", "tra %n settimane"]),
	"Colouring %n more week…": ("Colouring %n more weeks…", ["Noch %n Woche wird eingefärbt …", "Noch %n Wochen werden eingefärbt …"], ["Ancora %n settimana da colorare…", "Ancora %n settimane da colorare…"]),
	"and %n more photo": ("and %n more photos", ["und %n weiteres Foto", "und %n weitere Fotos"], ["e %n altra foto", "e altre %n foto"]),
	"%n photo is dated before your birth date, before 1900 or in the future and is not shown.": ("%n photos are dated before your birth date, before 1900 or in the future and are not shown.", ["%n Foto ist vor deinem Geburtsdatum, vor 1900 oder in der Zukunft datiert und wird nicht gezeigt.", "%n Fotos sind vor deinem Geburtsdatum, vor 1900 oder in der Zukunft datiert und werden nicht gezeigt."], ["%n foto ha una data precedente alla tua nascita, al 1900 o futura e non è mostrata.", "%n foto hanno una data precedente alla tua nascita, al 1900 o futura e non sono mostrate."]),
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
