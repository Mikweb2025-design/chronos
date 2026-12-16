#!/usr/bin/env python3
"""
Adds the 1.3 strings (film editor, player, empty states, ceremonies) to
l10n/{en,de,it}.{json,js} without touching any other entry (add-only merge,
existing translations win).

Run: python3 scripts/add-l10n-editor.py
"""
import json
import os

DE = {}
IT = {}

def add(en, de, it):
	DE[en] = de
	IT[en] = it

add("Film editor", "Film-Editor", "Editor del film")
add("Edit the storyboard", "Storyboard bearbeiten", "Modifica lo storyboard")
add("Unsaved changes", "Ungespeicherte Änderungen", "Modifiche non salvate")
add("History", "Verlauf", "Cronologia")
add("Undo", "Rückgängig", "Annulla")
add("Redo", "Wiederholen", "Ripeti")
add("Undo (Ctrl+Z)", "Rückgängig (Strg+Z)", "Annulla (Ctrl+Z)")
add("Redo (Ctrl+Shift+Z)", "Wiederholen (Strg+Umschalt+Z)", "Ripeti (Ctrl+Maiusc+Z)")
add("Drag the pictures to reorder them, or use the arrow buttons. Click a picture to jump to it in the preview.", "Ziehe die Bilder, um sie umzusortieren, oder nutze die Pfeil-Schaltflächen. Ein Klick auf ein Bild springt in der Vorschau dorthin.", "Trascina le immagini per riordinarle o usa i pulsanti freccia. Un clic su un'immagine porta l'anteprima a quel punto.")
add("Clips in the film", "Clips im Film", "Clip nel film")
add("Video", "Video", "Video")
add("Selected clip", "Ausgewählter Clip", "Clip selezionato")
add("Clip %s of %s", "Clip %s von %s", "Clip %s di %s")
add("Clip %s of %s, %s seconds", "Clip %s von %s, %s Sekunden", "Clip %s di %s, %s secondi")
add("Move earlier", "Nach vorn", "Sposta prima")
add("Move later", "Nach hinten", "Sposta dopo")
add("Duration of this clip", "Dauer dieses Clips", "Durata di questo clip")
add("Shorter by half a second", "Eine halbe Sekunde kürzer", "Mezzo secondo più corto")
add("Longer by half a second", "Eine halbe Sekunde länger", "Mezzo secondo più lungo")
add("Remove clip", "Clip entfernen", "Rimuovi clip")
add("Title card", "Titeltafel", "Titolo iniziale")
add("No title card", "Keine Titeltafel", "Nessun titolo")
add("No music (silent)", "Keine Musik (stumm)", "Nessuna musica (muto)")
add("Save changes", "Änderungen speichern", "Salva le modifiche")
add("Saving…", "Wird gespeichert…", "Salvataggio…")
add("Saved", "Gespeichert", "Salvato")
add("Undone", "Rückgängig gemacht", "Annullato")
add("Redone", "Wiederhergestellt", "Ripristinato")
add("Clip moved to position %s of %s", "Clip auf Position %s von %s verschoben", "Clip spostato alla posizione %s di %s")
add("Clip duration %s seconds", "Clip-Dauer %s Sekunden", "Durata del clip %s secondi")
add("Clip removed, %s left", "Clip entfernt, %s übrig", "Clip rimosso, ne restano %s")
add("Title changed", "Titel geändert", "Titolo modificato")
add("Music changed", "Musik geändert", "Musica cambiata")
add("Music off", "Musik aus", "Musica spenta")
add("Play / pause (space)", "Wiedergabe / Pause (Leertaste)", "Riproduci / pausa (spazio)")
add("Sound (M)", "Ton (M)", "Audio (M)")
add("Fullscreen (F)", "Vollbild (F)", "Schermo intero (F)")
add("Fullscreen", "Vollbild", "Schermo intero")
add("Exit fullscreen", "Vollbild beenden", "Esci dallo schermo intero")
add("Keys: space play, arrows seek, F fullscreen, M sound.", "Tasten: Leertaste Wiedergabe, Pfeile spulen, F Vollbild, M Ton.", "Tasti: spazio riproduci, frecce scorri, F schermo intero, M audio.")
add("Only films can be edited", "Nur Filme lassen sich bearbeiten", "Si possono modificare solo i film")
add("The title must have 1 to 200 characters", "Der Titel muss 1 bis 200 Zeichen haben", "Il titolo deve avere da 1 a 200 caratteri")
add("The settings are too large", "Die Einstellungen sind zu groß", "Le impostazioni sono troppo grandi")
add("The storyboard is too large", "Das Storyboard ist zu groß", "Lo storyboard è troppo grande")
add("Unknown file in the film", "Unbekannte Datei im Film", "File sconosciuto nel film")
add("A film needs at least one clip", "Ein Film braucht mindestens einen Clip", "Un film ha bisogno di almeno un clip")
add("Unknown music track", "Unbekannter Musiktitel", "Brano musicale sconosciuto")
add("Project is rendering", "Das Projekt wird gerade gerendert", "Il progetto è in rendering")

add("Speed", "Tempo", "Velocità")
add("Loop on", "Wiederholung an", "Ripetizione attiva")
add("Loop off", "Wiederholung aus", "Ripetizione spenta")
add("Keys: space play, arrows step, Home and End jump.", "Tasten: Leertaste Wiedergabe, Pfeile einzeln, Pos1 und Ende springen.", "Tasti: spazio riproduci, frecce un fotogramma, Home e Fine saltano.")
add("Create your first capsule", "Erste Kapsel erstellen", "Crea la tua prima capsula")
add("Write a letter, add photos, pick a day. Chronos keeps it locked until then.", "Schreibe einen Brief, füge Fotos hinzu, wähle einen Tag. Chronos hält sie bis dahin verschlossen.", "Scrivi una lettera, aggiungi foto, scegli un giorno. Chronos la tiene chiusa fino ad allora.")
add("Build the first film", "Ersten Film bauen", "Crea il primo film")
add("Pick a year or a folder above and build your first film. You can tune every clip before it renders.", "Wähle oben ein Jahr oder einen Ordner und baue deinen ersten Film. Jeden Clip kannst du vor dem Rendern anpassen.", "Scegli sopra un anno o una cartella e crea il tuo primo film. Puoi ritoccare ogni clip prima del rendering.")
add("Make the first timelapse", "Ersten Zeitraffer erstellen", "Crea il primo timelapse")
add("Choose a person or a folder and Chronos lines the photos up, one frame per month.", "Wähle eine Person oder einen Ordner, und Chronos reiht die Fotos auf, ein Bild pro Monat.", "Scegli una persona o una cartella e Chronos allinea le foto, un fotogramma al mese.")
add("Your story starts here.", "Deine Geschichte beginnt hier.", "La tua storia inizia qui.")
add("Chronos finds your photos in Files by itself. Add a few, or pick the folders below, and your memories show up here.", "Chronos findet deine Fotos in Dateien von selbst. Füge ein paar hinzu oder wähle unten die Ordner, dann erscheinen hier deine Erinnerungen.", "Chronos trova da solo le tue foto in File. Aggiungine qualcuna o scegli le cartelle qui sotto e i tuoi ricordi compaiono qui.")
add("Photos in this capsule", "Fotos in dieser Kapsel", "Foto in questa capsula")
add("Nothing here yet.", "Hier ist noch nichts.", "Ancora niente qui.")

# -- strings added later in 1.3 are appended below by the visual pass
EXTRA_DE = {}
EXTRA_IT = {}
DE.update(EXTRA_DE)
IT.update(EXTRA_IT)

ROOT = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'l10n')


def merge(locale):
	path = os.path.join(ROOT, locale + '.json')
	with open(path, encoding='utf-8') as handle:
		data = json.load(handle)
	tr = data['translations']
	tab = locale == 'en'
	for source in DE:
		if source not in tr:
			tr[source] = source if locale == 'en' else (DE if locale == 'de' else IT)[source]
	if not tab:
		data['translations'] = dict(sorted(tr.items()))
	indent = '\t' if tab else 4
	with open(path, 'w', encoding='utf-8') as handle:
		json.dump(data, handle, ensure_ascii=False, indent=indent)
		handle.write('\n')

	pad = '' if tab else '    '
	body = json.dumps(data['translations'], ensure_ascii=False, indent=indent).replace('\n', '\n' + pad)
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
