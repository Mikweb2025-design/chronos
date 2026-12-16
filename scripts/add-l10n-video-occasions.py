#!/usr/bin/env python3
"""
Adds the video-support and occasion-template strings to l10n/{en,de,it}.{json,js}
without touching any other entry (add-only merge, existing translations win).

Run: python3 scripts/add-l10n-video-occasions.py
"""
import json
import os

DE = {
	"Classic": "Klassisch",
	"Wedding": "Hochzeit",
	"Baptism": "Taufe",
	"Anniversary": "Jahrestag",
	"Birthday": "Geburtstag",
	"Graduation": "Abschluss",
	"A wedding memory for": "Eine Hochzeitserinnerung für",
	"A baptism memory for": "Eine Tauf­erinnerung für",
	"An anniversary memory for": "Eine Jahrestag­erinnerung für",
	"A birthday memory for": "Eine Geburtstagserinnerung für",
	"A graduation memory for": "Eine Abschlusserinnerung für",
	"%s is collecting memories. Leave a few words, photos or videos. It only takes a minute.": "%s sammelt Erinnerungen. Hinterlasse ein paar Worte, Fotos oder Videos. Es dauert nur eine Minute.",
	"Photos and videos": "Fotos und Videos",
	"Add more photos or videos": "Weitere Fotos oder Videos hinzufügen",
	"Choose photos or videos": "Fotos oder Videos auswählen",
	"Up to %s photos (max %s each) and %s videos (max %s each)": "Bis zu %s Fotos (je max. %s) und %s Videos (je max. %s)",
	"Only %s will see what you send. Nothing is published, and nothing about you is stored except your name, your message, your photos and your videos.": "Nur %s sieht, was du sendest. Nichts wird veröffentlicht, und außer deinem Namen, deiner Nachricht, deinen Fotos und deinen Videos wird nichts über dich gespeichert.",
	"You can add up to %s videos.": "Du kannst bis zu %s Videos hinzufügen.",
	"“%s” is not a photo or video and was left out.": "„%s“ ist kein Foto und kein Video und wurde ausgelassen.",
	"Write a message or add a photo or video.": "Schreibe eine Nachricht oder füge ein Foto oder Video hinzu.",
	"You can add up to 2 videos.": "Du kannst bis zu 2 Videos hinzufügen.",
	"A video is larger than 100 MB.": "Ein Video ist größer als 100 MB.",
	"Only photos and videos can be added (JPEG, PNG, WebP, GIF, HEIC, MP4, WebM, MOV).": "Es können nur Fotos und Videos hinzugefügt werden (JPEG, PNG, WebP, GIF, HEIC, MP4, WebM, MOV).",
	"The memory box cannot take more files right now. Please tell the person who invited you.": "Die Erinnerungsbox kann gerade keine weiteren Dateien aufnehmen. Bitte sag der Person Bescheid, die dich eingeladen hat.",
	"Friends and family can leave a message, photos or videos through a link, without an account. You decide what goes into the capsule.": "Freunde und Familie können über einen Link, ohne Konto, eine Nachricht, Fotos oder Videos hinterlassen. Du entscheidest, was in die Kapsel kommt.",
	"Video %s from %s": "Video %s von %s",
	"Approved text is added to the letter under the sender’s name, approved photos and videos become items of the capsule. You have to review everything before you can seal the capsule.": "Angenommener Text wird unter dem Namen des Absenders an den Brief angehängt, angenommene Fotos und Videos werden Elemente der Kapsel. Vor dem Versiegeln musst du alles geprüft haben.",
	"The message and the photos and videos from %s are deleted for good.": "Die Nachricht sowie die Fotos und Videos von %s werden endgültig gelöscht.",
	"Occasion": "Anlass",
	"Sets the colours, seal and animation of this capsule.": "Legt Farben, Siegel und Animation dieser Kapsel fest.",
}

IT = {
	"Classic": "Classica",
	"Wedding": "Matrimonio",
	"Baptism": "Battesimo",
	"Anniversary": "Anniversario",
	"Birthday": "Compleanno",
	"Graduation": "Laurea",
	"A wedding memory for": "Un ricordo di matrimonio per",
	"A baptism memory for": "Un ricordo di battesimo per",
	"An anniversary memory for": "Un ricordo di anniversario per",
	"A birthday memory for": "Un ricordo di compleanno per",
	"A graduation memory for": "Un ricordo di laurea per",
	"%s is collecting memories. Leave a few words, photos or videos. It only takes a minute.": "%s sta raccogliendo ricordi. Lascia due parole, foto o video. Basta un minuto.",
	"Photos and videos": "Foto e video",
	"Add more photos or videos": "Aggiungi altre foto o video",
	"Choose photos or videos": "Scegli foto o video",
	"Up to %s photos (max %s each) and %s videos (max %s each)": "Fino a %s foto (max %s ciascuna) e %s video (max %s ciascuno)",
	"Only %s will see what you send. Nothing is published, and nothing about you is stored except your name, your message, your photos and your videos.": "Solo %s vedrà ciò che invii. Nulla viene pubblicato e di te non viene salvato altro che il tuo nome, il tuo messaggio, le tue foto e i tuoi video.",
	"You can add up to %s videos.": "Puoi aggiungere fino a %s video.",
	"“%s” is not a photo or video and was left out.": "“%s” non è una foto né un video ed è stato escluso.",
	"Write a message or add a photo or video.": "Scrivi un messaggio o aggiungi una foto o un video.",
	"You can add up to 2 videos.": "Puoi aggiungere fino a 2 video.",
	"A video is larger than 100 MB.": "Un video supera i 100 MB.",
	"Only photos and videos can be added (JPEG, PNG, WebP, GIF, HEIC, MP4, WebM, MOV).": "Si possono aggiungere solo foto e video (JPEG, PNG, WebP, GIF, HEIC, MP4, WebM, MOV).",
	"The memory box cannot take more files right now. Please tell the person who invited you.": "La scatola dei ricordi non può accettare altri file in questo momento. Avvisa la persona che ti ha invitato.",
	"Friends and family can leave a message, photos or videos through a link, without an account. You decide what goes into the capsule.": "Amici e familiari possono lasciare un messaggio, foto o video tramite un link, senza account. Decidi tu cosa entra nella capsula.",
	"Video %s from %s": "Video %s di %s",
	"Approved text is added to the letter under the sender’s name, approved photos and videos become items of the capsule. You have to review everything before you can seal the capsule.": "Il testo approvato viene aggiunto alla lettera sotto il nome del mittente, le foto e i video approvati diventano elementi della capsula. Devi rivedere tutto prima di poter sigillare la capsula.",
	"The message and the photos and videos from %s are deleted for good.": "Il messaggio e le foto e i video di %s vengono cancellati definitivamente.",
	"Occasion": "Occasione",
	"Sets the colours, seal and animation of this capsule.": "Imposta colori, sigillo e animazione di questa capsula.",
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
	data['translations'] = dict(sorted(tr.items()))
	indent = 4
	with open(path, 'w', encoding='utf-8') as handle:
		json.dump(data, handle, ensure_ascii=False, indent=indent)
		handle.write('\n')

	body = json.dumps(data['translations'], ensure_ascii=False, indent=indent)
	body = body.replace('\n', '\n    ')
	plural_form = json.dumps(data['pluralForm'])
	js = 'OC.L10N.register(\n    "chronos",\n    ' + body + ',\n    ' + plural_form + '\n);\n'
	with open(os.path.join(ROOT, locale + '.js'), 'w', encoding='utf-8') as handle:
		handle.write(js)


if __name__ == '__main__':
	for code in ('en', 'de', 'it'):
		merge(code)
		print('merged', code)
