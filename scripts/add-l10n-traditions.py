#!/usr/bin/env python3
"""Adds the strings of "Traditions" (1.10.0) to l10n/{en,de,it}. Existing entries are kept.

Run: python3 scripts/add-l10n-traditions.py
"""
import json
import os

# source: (German, Italian)
STRINGS = {
	"Traditions": ("Traditionen", "Tradizioni"),
	"What you do again every year, found in your own photos.": ("Was bei dir jedes Jahr wiederkommt, gefunden in deinen eigenen Fotos.", "Ciò che rifai ogni anno, trovato nelle tue foto."),
	"Reading your years…": ("Deine Jahre werden gelesen …", "Lettura dei tuoi anni…"),
	"There are no photos in your index yet. Choose your photo folders on the overview page.": ("Dein Index enthält noch keine Fotos. Wähle deine Fotoordner auf der Übersichtsseite.", "Il tuo indice non contiene ancora foto. Scegli le cartelle delle foto nella panoramica."),
	"Name": ("Name", "Nome"),
	"Save": ("Speichern", "Salva"),
	"No photos in %s": ("Keine Fotos in %s", "Nessuna foto nel %s"),
	"Seal a capsule for next time": ("Kapsel für das nächste Mal versiegeln", "Sigilla una capsula per la prossima volta"),
	"Making the film…": ("Film wird erstellt …", "Creazione del film…"),
	"Film through the years": ("Film durch die Jahre", "Film attraverso gli anni"),
	"Rename": ("Umbenennen", "Rinomina"),
	"Not a tradition": ("Keine Tradition", "Non è una tradizione"),
	"No tradition found yet": ("Noch keine Tradition gefunden", "Nessuna tradizione trovata"),
	"A tradition needs photos from at least three different years.": ("Eine Tradition braucht Fotos aus mindestens drei verschiedenen Jahren.", "Una tradizione richiede foto di almeno tre anni diversi."),
	"Nothing in your photos comes back at the same time in three years. Chronos only shows what it can prove.": ("Nichts in deinen Fotos kehrt in drei Jahren zur selben Zeit wieder. Chronos zeigt nur, was es belegen kann.", "Nelle tue foto nulla si ripete nello stesso periodo per tre anni. Chronos mostra solo ciò che può dimostrare."),
	"Your photos carry no location, so only days with unusually many photos can be compared.": ("Deine Fotos enthalten keinen Aufnahmeort, deshalb werden nur Tage mit ungewöhnlich vielen Fotos verglichen.", "Le tue foto non hanno una posizione, quindi si confrontano solo i giorni con insolitamente molte foto."),
	"Year by year": ("Jahr für Jahr", "Anno per anno"),
	"Photo from %s": ("Foto vom %s", "Foto del %s"),
	"No photos this year": ("Keine Fotos in diesem Jahr", "Nessuna foto quest’anno"),
	"All traditions": ("Alle Traditionen", "Tutte le tradizioni"),
	"Bring back": ("Zurückholen", "Ripristina"),
	"years of photos": ("Jahre Fotos", "anni di foto"),
	"last time": ("zuletzt", "ultima volta"),
	"Now": ("Jetzt", "Ora"),
	"around %s": ("um den %s", "intorno al %s"),
	"At home around %s": ("Zu Hause um den %s", "A casa intorno al %s"),
	"Out around %s": ("Unterwegs um den %s", "Fuori intorno al %s"),
	"Not since %s": ("Nicht mehr seit %s", "Non più dal %s"),
	"It is that time of the year": ("Jetzt ist wieder die Zeit dafür", "È di nuovo quel periodo dell’anno"),
	"Kept this time.": ("Diesmal schon gepflegt.", "Questa volta già fatto."),
	"Tradition not found": ("Tradition nicht gefunden", "Tradizione non trovata"),
}

# singular: (plural, [German], [Italian])
PLURALS = {
	"%n year": ("%n years", ["%n Jahr", "%n Jahre"], ["%n anno", "%n anni"]),
	"%n photo": ("%n photos", ["%n Foto", "%n Fotos"], ["%n foto", "%n foto"]),
	"%n year in a row": ("%n years in a row", ["%n Jahr in Folge", "%n Jahre in Folge"], ["%n anno di fila", "%n anni di fila"]),
	"%n hidden tradition": ("%n hidden traditions", ["%n ausgeblendete Tradition", "%n ausgeblendete Traditionen"], ["%n tradizione nascosta", "%n tradizioni nascoste"]),
	"day to go": ("days to go", ["Tag bis dahin", "Tage bis dahin"], ["giorno mancante", "giorni mancanti"]),
	"Due again in %n day": ("Due again in %n days", ["In %n Tag wieder fällig", "In %n Tagen wieder fällig"], ["Di nuovo tra %n giorno", "Di nuovo tra %n giorni"]),
	"Wheel of your years with %n tradition. The list below describes it.": (
		"Wheel of your years with %n traditions. The list below describes them.",
		["Jahresrad mit %n Tradition. Die Liste darunter beschreibt sie.", "Jahresrad mit %n Traditionen. Die Liste darunter beschreibt sie."],
		["Ruota dei tuoi anni con %n tradizione. L’elenco sotto la descrive.", "Ruota dei tuoi anni con %n tradizioni. L’elenco sotto le descrive."]),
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
