#!/usr/bin/env python3
"""Adds the strings of "Journeys" (1.13.0) to l10n/{en,de,it}. Existing entries are kept.

Run: python3 scripts/add-l10n-journeys.py
"""
import json
import os

# source: (German, Italian)
STRINGS = {
	"Journeys": ("Reisen", "Viaggi"),
	"Every time you left home, drawn from where your photos were taken: each loop is one journey, in its true direction.": ("Jedes Mal, wenn du fort warst, gezeichnet aus den Orten deiner Fotos: Jede Schleife ist eine Reise, in ihrer echten Richtung.", "Ogni volta che sei partito, disegnata dai luoghi delle tue foto: ogni anello è un viaggio, nella sua vera direzione."),
	"Retracing your steps…": ("Deine Wege werden nachgezeichnet…", "Ripercorro i tuoi passi…"),
	"A journey needs photos with a location. Switch on location in your camera, or choose the folders that have it on the overview page.": ("Eine Reise braucht Fotos mit Standort. Schalte den Standort in der Kamera ein oder wähle auf der Übersicht die Ordner, deren Fotos ihn haben.", "Per un viaggio servono foto con la posizione. Attivala nella fotocamera oppure scegli nella panoramica le cartelle che ce l'hanno."),
	"No places yet": ("Noch keine Orte", "Ancora nessun luogo"),
	"No journey yet": ("Noch keine Reise", "Ancora nessun viaggio"),
	"Still looking for your home": ("Dein Zuhause wird noch gesucht", "Sto ancora cercando casa tua"),
	"All your located photos are within 60 km of home, or too few were taken away to call it a journey.": ("Alle Fotos mit Standort liegen höchstens 60 km von zu Hause entfernt, oder unterwegs waren es zu wenige für eine Reise.", "Tutte le foto con posizione sono entro 60 km da casa, oppure quelle scattate fuori sono troppo poche per chiamarlo viaggio."),
	"Home is found once one place has photos on at least 10 different days.": ("Dein Zuhause steht fest, sobald ein Ort Fotos von mindestens 10 verschiedenen Tagen hat.", "Casa viene riconosciuta quando un luogo ha foto di almeno 10 giorni diversi."),
	"Home is in the middle. The farther out, the more the distances are squeezed together.": ("Zuhause ist in der Mitte. Je weiter außen, desto enger rücken die Entfernungen zusammen.", "Casa è al centro. Più si va verso l'esterno, più le distanze si stringono."),
	"km, at least, on your journeys": ("km mindestens auf deinen Reisen", "km, almeno, nei tuoi viaggi"),
	"Times around the Earth: %s": ("Erdumrundungen: %s", "Giri della Terra: %s"),
	"Replay my journeys": ("Meine Reisen abspielen", "Rivivi i miei viaggi"),
	"Farthest: %s km": ("Am weitesten: %s km", "Il più lontano: %s km"),
	"farthest point %s km %s": ("weitester Punkt %s km %s", "punto più lontano %s km a %s"),
	"north": ("nördlich", "nord"),
	"northeast": ("nordöstlich", "nord-est"),
	"east": ("östlich", "est"),
	"southeast": ("südöstlich", "sud-est"),
	"south": ("südlich", "sud"),
	"southwest": ("südwestlich", "sud-ovest"),
	"west": ("westlich", "ovest"),
	"northwest": ("nordwestlich", "nord-ovest"),
	"Off to the north": ("Ab in den Norden", "Verso nord"),
	"Off to the northeast": ("Ab in den Nordosten", "Verso nord-est"),
	"Off to the east": ("Ab in den Osten", "Verso est"),
	"Off to the southeast": ("Ab in den Südosten", "Verso sud-est"),
	"Off to the south": ("Ab in den Süden", "Verso sud"),
	"Off to the southwest": ("Ab in den Südwesten", "Verso sud-ovest"),
	"Off to the west": ("Ab in den Westen", "Verso ovest"),
	"Off to the northwest": ("Ab in den Nordwesten", "Verso nord-ovest"),
	"N": ("N", "N"),
	"E": ("O", "E"),
	"S": ("S", "S"),
	"W": ("W", "O"),
	"%s km": ("%s km", "%s km"),
	"Open a photo of this journey": ("Ein Foto dieser Reise öffnen", "Apri una foto di questo viaggio"),
	"Film of this journey": ("Film dieser Reise", "Film di questo viaggio"),
	"Logbook": ("Logbuch", "Diario di bordo"),
	"Older journeys count in the totals but are not listed.": ("Ältere Reisen zählen in den Summen mit, sind aber nicht aufgeführt.", "I viaggi più vecchi contano nei totali ma non sono elencati."),
	"Home is the place with photos on the most days. A journey is time spent more than 60 km from it; distances are straight lines between the places photographed.": ("Zuhause ist der Ort mit Fotos an den meisten Tagen. Eine Reise ist Zeit mehr als 60 km davon entfernt; Entfernungen sind Luftlinien zwischen den fotografierten Orten.", "Casa è il luogo con foto nel maggior numero di giorni. Un viaggio è tempo passato a più di 60 km da lì; le distanze sono in linea d'aria tra i luoghi fotografati."),
	"Chart of your journeys around home. The logbook below lists each one.": ("Diagramm deiner Reisen rund um dein Zuhause. Das Logbuch darunter führt jede einzeln auf.", "Grafico dei tuoi viaggi intorno a casa. Il diario qui sotto li elenca uno per uno."),
	"Journey not found": ("Reise nicht gefunden", "Viaggio non trovato"),
}

# (singular, plural): (German forms, Italian forms)
PLURALS = {
	("%s of your %n photo carries a location.", "%s of your %n photos carry a location."): (
		["%s von %n Foto hat einen Standort.", "%s von %n Fotos haben einen Standort."],
		["%s foto su %n ha la posizione.", "%s foto su %n hanno la posizione."]),
	("%n journey", "%n journeys"): (["%n Reise", "%n Reisen"], ["%n viaggio", "%n viaggi"]),
	("%n day away", "%n days away"): (["%n Tag unterwegs", "%n Tage unterwegs"], ["%n giorno fuori casa", "%n giorni fuori casa"]),
	("Longest: %n day", "Longest: %n days"): (["Am längsten: %n Tag", "Am längsten: %n Tage"], ["Il più lungo: %n giorno", "Il più lungo: %n giorni"]),
	("%n day", "%n days"): (["%n Tag", "%n Tage"], ["%n giorno", "%n giorni"]),
}

ROOT = os.path.join(os.path.dirname(__file__), '..', 'l10n')


def merge(locale):
	path = os.path.join(ROOT, locale + '.json')
	with open(path, encoding='utf-8') as handle:
		data = json.load(handle)
	index = {'de': 0, 'it': 1}.get(locale)
	for source, forms in STRINGS.items():
		data['translations'].setdefault(source, source if index is None else forms[index])
	for (one, many), forms in PLURALS.items():
		key = '_%s_::_%s_' % (one, many)
		data['translations'].setdefault(key, [one, many] if index is None else forms[index])
	body = json.dumps(data['translations'], ensure_ascii=False, indent=4)
	with open(path, 'w', encoding='utf-8') as handle:
		json.dump(data, handle, ensure_ascii=False, indent=4)
		handle.write('\n')
	js = 'OC.L10N.register(\n    "chronos",\n    ' + body + ',\n' + json.dumps(data['pluralForm']) + ');\n'
	with open(os.path.join(ROOT, locale + '.js'), 'w', encoding='utf-8') as handle:
		handle.write(js)


if __name__ == '__main__':
	for code in ('en', 'de', 'it'):
		merge(code)
		print('merged', code)
