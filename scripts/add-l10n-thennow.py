#!/usr/bin/env python3
"""Adds the strings of "Then & now" (1.9.0) to l10n/{en,de,it}. Existing entries are kept.

Run: python3 scripts/add-l10n-thennow.py
"""
import json
import os

DE = {
	"%s percent then, %s percent now": "%s Prozent damals, %s Prozent heute",
	"%s photos carry a location, but no two that fit together are at least a year apart. You can pick any two photos and compare them.": "%s Fotos haben einen Aufnahmeort, aber keine zwei passenden liegen mindestens ein Jahr auseinander. Du kannst zwei beliebige Fotos auswählen und vergleichen.",
	"Align automatically": "Automatisch ausrichten",
	"Aligned automatically": "Automatisch ausgerichtet",
	"Bring back hidden suggestions": "Ausgeblendete Vorschläge zurückholen",
	"Capsule that is not sealed yet": "Noch nicht versiegelte Kapsel",
	"Choose two photos": "Zwei Fotos auswählen",
	"Choose your photo folders on the overview page, or pick two photos by hand.": "Wähle deine Fotoordner auf der Übersichtsseite oder suche zwei Fotos selbst aus.",
	"Chronos finds photos you took at the same place years apart and lays them over each other.": "Chronos findet Fotos, die du mit Jahren Abstand am selben Ort gemacht hast, und legt sie übereinander.",
	"Compare these two": "Diese beiden vergleichen",
	"Compare two photos": "Zwei Fotos vergleichen",
	"Divider between then and now": "Trennlinie zwischen damals und heute",
	"Drag the newer photo until both views meet. Two fingers zoom and turn it.": "Verschiebe das neuere Foto, bis beide Ansichten übereinanderliegen. Mit zwei Fingern kannst du zoomen und drehen.",
	"Fine-tune": "Feinabstimmung",
	"Hide this person": "Diese Person ausblenden",
	"Hide this place": "Diesen Ort ausblenden",
	"Keep this comparison": "Vergleich behalten",
	"Layout": "Anordnung",
	"Move down": "Nach unten",
	"Move left": "Nach links",
	"Move right": "Nach rechts",
	"Move the newer photo": "Neueres Foto verschieben",
	"Move up": "Nach oben",
	"No clear match was found. Please align the photos by hand.": "Keine eindeutige Übereinstimmung gefunden. Bitte richte die Fotos von Hand aus.",
	"No place with photos from different years yet.": "Noch kein Ort mit Fotos aus verschiedenen Jahren.",
	"None of the %s photos carries a location, so Chronos cannot find places by itself. You can still pick any two photos and compare them.": "Keines der %s Fotos enthält einen Aufnahmeort, deshalb kann Chronos keine Orte finden. Du kannst trotzdem zwei beliebige Fotos auswählen und vergleichen.",
	"Not a good pair": "Kein gutes Paar",
	"Now": "Heute",
	"Now: %s": "Heute: %s",
	"One of the photos cannot be shown.": "Eines der Fotos kann nicht angezeigt werden.",
	"Opposite season": "Andere Jahreszeit",
	"People": "Personen",
	"Places": "Orte",
	"Please choose two different photos.": "Bitte wähle zwei verschiedene Fotos aus.",
	"Preview of the picture": "Vorschau des Bildes",
	"Put into the capsule": "In die Kapsel legen",
	"Remove this pair": "Dieses Paar entfernen",
	"Reset": "Zurücksetzen",
	"Rotate": "Drehen",
	"Same time of year": "Gleiche Jahreszeit",
	"Save to Files": "In Dateien speichern",
	"Saved as %s.": "Gespeichert als %s.",
	"Show in Files": "In Dateien anzeigen",
	"Show the photo from %s in Files": "Foto vom %s in Dateien anzeigen",
	"Show the years": "Jahre anzeigen",
	"Side by side": "Nebeneinander",
	"Similar view": "Ähnlicher Blick",
	"Split at the divider": "An der Trennlinie geteilt",
	"Step back": "Schritt zurück",
	"Step forward": "Schritt vor",
	"Taken on the same day": "Am selben Tag aufgenommen",
	"The pair is removed. Your photos stay where they are.": "Das Paar ist entfernt. Deine Fotos bleiben, wo sie sind.",
	"The picture could not be saved.": "Das Bild konnte nicht gespeichert werden.",
	"The picture is in the capsule.": "Das Bild liegt in der Kapsel.",
	"The place of a photo is only used on this server to group your photos. It is never shown and never sent to a map service, and a saved comparison does not contain it.": "Der Aufnahmeort dient nur auf diesem Server dazu, deine Fotos zu gruppieren. Er wird nie angezeigt und nie an einen Kartendienst gesendet, und ein gespeicherter Vergleich enthält ihn nicht.",
	"The same place, years apart": "Derselbe Ort, Jahre später",
	"Then": "Damals",
	"Then & now": "Damals & heute",
	"Then and now": "Damals und heute",
	"Then: %s": "Damals: %s",
	"There are no photos in the index yet.": "Im Index sind noch keine Fotos.",
	"This date may come from the file, not from the camera.": "Dieses Datum stammt möglicherweise von der Datei, nicht von der Kamera.",
	"To put it into a capsule, create one first. It stays open until you seal it.": "Um ihn in eine Kapsel zu legen, erstelle zuerst eine. Sie bleibt offen, bis du sie versiegelst.",
	"Very similar view": "Fast derselbe Blick",
	"Years at this place": "Jahre an diesem Ort",
	"Years to compare": "Jahre im Vergleich",
	"You will not see this suggestion again.": "Dieser Vorschlag erscheint nicht mehr.",
	"Your own pairs": "Deine eigenen Paare",
	"Your photos do not say where they were taken.": "Deine Fotos verraten nicht, wo sie entstanden sind.",
	"Zoom": "Zoom",
}

IT = {
	"%s percent then, %s percent now": "%s per cento allora, %s per cento oggi",
	"%s photos carry a location, but no two that fit together are at least a year apart. You can pick any two photos and compare them.": "%s foto hanno una posizione, ma non ce ne sono due adatte scattate ad almeno un anno di distanza. Puoi scegliere due foto qualsiasi e confrontarle.",
	"Align automatically": "Allinea automaticamente",
	"Aligned automatically": "Allineate automaticamente",
	"Bring back hidden suggestions": "Ripristina i suggerimenti nascosti",
	"Capsule that is not sealed yet": "Capsula non ancora sigillata",
	"Choose two photos": "Scegli due foto",
	"Choose your photo folders on the overview page, or pick two photos by hand.": "Scegli le cartelle delle foto nella panoramica oppure seleziona due foto a mano.",
	"Chronos finds photos you took at the same place years apart and lays them over each other.": "Chronos trova le foto che hai scattato nello stesso posto a distanza di anni e le sovrappone.",
	"Compare these two": "Confronta queste due",
	"Compare two photos": "Confronta due foto",
	"Divider between then and now": "Divisore tra allora e oggi",
	"Drag the newer photo until both views meet. Two fingers zoom and turn it.": "Trascina la foto più recente finché le due viste coincidono. Con due dita puoi ingrandirla e ruotarla.",
	"Fine-tune": "Regola",
	"Hide this person": "Nascondi questa persona",
	"Hide this place": "Nascondi questo luogo",
	"Keep this comparison": "Conserva il confronto",
	"Layout": "Disposizione",
	"Move down": "Sposta in basso",
	"Move left": "Sposta a sinistra",
	"Move right": "Sposta a destra",
	"Move the newer photo": "Sposta la foto più recente",
	"Move up": "Sposta in alto",
	"No clear match was found. Please align the photos by hand.": "Nessuna corrispondenza chiara. Allinea le foto a mano.",
	"No place with photos from different years yet.": "Ancora nessun luogo con foto di anni diversi.",
	"None of the %s photos carries a location, so Chronos cannot find places by itself. You can still pick any two photos and compare them.": "Nessuna delle %s foto contiene una posizione, quindi Chronos non può trovare i luoghi da solo. Puoi comunque scegliere due foto qualsiasi e confrontarle.",
	"Not a good pair": "Non è una buona coppia",
	"Now": "Oggi",
	"Now: %s": "Oggi: %s",
	"One of the photos cannot be shown.": "Una delle foto non può essere mostrata.",
	"Opposite season": "Stagione opposta",
	"People": "Persone",
	"Places": "Luoghi",
	"Please choose two different photos.": "Scegli due foto diverse.",
	"Preview of the picture": "Anteprima dell’immagine",
	"Put into the capsule": "Metti nella capsula",
	"Remove this pair": "Rimuovi questa coppia",
	"Reset": "Azzera",
	"Rotate": "Ruota",
	"Same time of year": "Stesso periodo dell’anno",
	"Save to Files": "Salva in File",
	"Saved as %s.": "Salvata come %s.",
	"Show in Files": "Mostra in File",
	"Show the photo from %s in Files": "Mostra in File la foto del %s",
	"Show the years": "Mostra gli anni",
	"Side by side": "Affiancate",
	"Similar view": "Vista simile",
	"Split at the divider": "Divisa sul divisore",
	"Step back": "Passo indietro",
	"Step forward": "Passo avanti",
	"Taken on the same day": "Scattate lo stesso giorno",
	"The pair is removed. Your photos stay where they are.": "La coppia è stata rimossa. Le tue foto restano dove sono.",
	"The picture could not be saved.": "Impossibile salvare l’immagine.",
	"The picture is in the capsule.": "L’immagine è nella capsula.",
	"The place of a photo is only used on this server to group your photos. It is never shown and never sent to a map service, and a saved comparison does not contain it.": "La posizione di una foto serve solo su questo server per raggruppare le tue foto. Non viene mai mostrata né inviata a un servizio di mappe, e un confronto salvato non la contiene.",
	"The same place, years apart": "Lo stesso posto, anni dopo",
	"Then": "Allora",
	"Then & now": "Allora e oggi",
	"Then and now": "Allora e oggi",
	"Then: %s": "Allora: %s",
	"There are no photos in the index yet.": "Nell’indice non ci sono ancora foto.",
	"This date may come from the file, not from the camera.": "Questa data potrebbe venire dal file, non dalla fotocamera.",
	"To put it into a capsule, create one first. It stays open until you seal it.": "Per metterlo in una capsula, creane prima una. Resta aperta finché non la sigilli.",
	"Very similar view": "Vista molto simile",
	"Years at this place": "Anni in questo luogo",
	"Years to compare": "Anni a confronto",
	"You will not see this suggestion again.": "Non vedrai più questo suggerimento.",
	"Your own pairs": "Le tue coppie",
	"Your photos do not say where they were taken.": "Le tue foto non dicono dove sono state scattate.",
	"Zoom": "Zoom",
}

# singular: (plural, [de one, de other], [it one, it other])
PLURALS = {
	"One place, %n year apart": ("One place, %n years apart", ["Ein Ort, %n Jahr dazwischen", "Ein Ort, %n Jahre dazwischen"], ["Un luogo, %n anno dopo", "Un luogo, %n anni dopo"]),
	"{name}, %n year apart": ("{name}, %n years apart", ["{name}, %n Jahr dazwischen", "{name}, %n Jahre dazwischen"], ["{name}, %n anno dopo", "{name}, %n anni dopo"]),
	"%n year in between": ("%n years in between", ["%n Jahr dazwischen", "%n Jahre dazwischen"], ["%n anno di distanza", "%n anni di distanza"]),
	"%n month in between": ("%n months in between", ["%n Monat dazwischen", "%n Monate dazwischen"], ["%n mese di distanza", "%n mesi di distanza"]),
	"%n day in between": ("%n days in between", ["%n Tag dazwischen", "%n Tage dazwischen"], ["%n giorno di distanza", "%n giorni di distanza"]),
	"%n year to walk through": ("%n years to walk through", ["%n Jahr zum Durchgehen", "%n Jahre zum Durchgehen"], ["%n anno da ripercorrere", "%n anni da ripercorrere"]),
	"Comparing how your photos are framed: %n to go.": ("Comparing how your photos are framed: %n left.", ["Bildausschnitte werden verglichen: noch %n Foto.", "Bildausschnitte werden verglichen: noch %n Fotos."], ["Confronto delle inquadrature: manca %n foto.", "Confronto delle inquadrature: mancano %n foto."]),
	"%n photo is still being compared in the background. Come back later for better pairs.": ("%n photos are still being compared in the background. Come back later for better pairs.", ["%n Foto wird noch im Hintergrund verglichen. Später gibt es bessere Paare.", "%n Fotos werden noch im Hintergrund verglichen. Später gibt es bessere Paare."], ["%n foto è ancora in fase di confronto in background. Torna più tardi per coppie migliori.", "%n foto sono ancora in fase di confronto in background. Torna più tardi per coppie migliori."]),
}

ROOT = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'l10n')


def merge(locale: str) -> None:
	path = os.path.join(ROOT, locale + '.json')
	with open(path, encoding='utf-8') as handle:
		data = json.load(handle)
	tr = data['translations']
	tab = False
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
