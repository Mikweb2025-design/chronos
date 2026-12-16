#!/usr/bin/env python3
"""
Adds the "On this day" and "Share a film" strings to l10n/{en,de,it}.{json,js} without
touching any other entry (add-only merge, existing translations win).

Run: python3 scripts/add-l10n-memories-share.py
"""
import json
import os

DE = {
	"%s of %s active links used.": "%s von %s aktiven Links verwendet.",
	"%s of %s visits": "%s von %s Aufrufen",
	"1 day": "1 Tag",
	"A film for you": "Ein Film für dich",
	"A film of this day": "Ein Film dieses Tages",
	"A film was shared with you": "Ein Film wurde mit dir geteilt",
	"Active": "Aktiv",
	"Also: %s": "Außerdem: %s",
	"Another film of yours is still being made.": "Ein anderer Film von dir wird noch erstellt.",
	"Anyone with the link can watch this film, without an account. Only the film is shared, nothing else from your files.": "Jeder mit dem Link kann diesen Film ohne Konto ansehen. Geteilt wird nur der Film, nichts sonst aus deinen Dateien.",
	"At least 4 characters. Share it another way than the link.": "Mindestens 4 Zeichen. Teile es auf einem anderen Weg als den Link.",
	"At most one notification a day, only if you have at least three photos or videos of this day in an earlier year. Chronos only reads its own index for this.": "Höchstens eine Benachrichtigung pro Tag, nur wenn du aus einem früheren Jahr mindestens drei Fotos oder Videos von diesem Tag hast. Chronos liest dafür nur seinen eigenen Index.",
	"Choose 1, 7 or 30 days, or no expiry": "Wähle 1, 7 oder 30 Tage oder kein Ablaufdatum",
	"Choose a day": "Tag wählen",
	"Chronos picks the best of every year and renders it with music, in the background.": "Chronos wählt das Beste aus jedem Jahr und rendert es mit Musik im Hintergrund.",
	"Chronos shows a year when it has at least %s photos or videos of the day, from the folders you chose.": "Chronos zeigt ein Jahr, wenn es mindestens %s Fotos oder Videos des Tages aus den von dir gewählten Ordnern hat.",
	"Create link": "Link erstellen",
	"Creating…": "Wird erstellt…",
	"Do not show this day": "Diesen Tag nicht zeigen",
	"Each time the film is started counts as one visit.": "Jeder Start des Films zählt als ein Aufruf.",
	"Expired": "Abgelaufen",
	"Film not found": "Film nicht gefunden",
	"Hidden days": "Ausgeblendete Tage",
	"Hides %s from the card and the notification.": "Blendet %s in der Karte und der Benachrichtigung aus.",
	"Limit of visits": "Begrenzung der Aufrufe",
	"Link": "Link",
	"Link copied": "Link kopiert",
	"Link not found": "Link nicht gefunden",
	"Links of this film": "Links zu diesem Film",
	"Loading…": "Wird geladen…",
	"Make a film of this day": "Film dieses Tages erstellen",
	"Making the film…": "Film wird erstellt…",
	"Memories of %s": "Erinnerungen vom %s",
	"Never expires": "Läuft nie ab",
	"Next day": "Nächster Tag",
	"Next photo": "Nächstes Foto",
	"No connection. Please try again.": "Keine Verbindung. Bitte versuche es erneut.",
	"No limit": "Keine Begrenzung",
	"No links yet. Create one to send this film to someone.": "Noch keine Links. Erstelle einen, um diesen Film zu verschicken.",
	"No memories to show for this day yet.": "Für diesen Tag gibt es noch keine Erinnerungen.",
	"Nobody can open the film with this link any more, right away. This cannot be undone.": "Niemand kann den Film mit diesem Link noch öffnen, sofort. Das lässt sich nicht rückgängig machen.",
	"Not available": "Nicht verfügbar",
	"Not this day": "Nicht diesen Tag",
	"Nothing from this day yet.": "Noch nichts von diesem Tag.",
	"Notify me at": "Benachrichtige mich um",
	"On this day": "An diesem Tag",
	"Only a finished mp4 or webm film can be shared": "Nur ein fertiger mp4- oder webm-Film kann geteilt werden",
	"Only a finished mp4 or webm film can be shared.": "Nur ein fertiger mp4- oder webm-Film kann geteilt werden.",
	"Open your memories of this day": "Erinnerungen an diesen Tag öffnen",
	"Opening…": "Wird geöffnet…",
	"Password": "Passwort",
	"Photo from %s": "Foto aus %s",
	"Photo viewer": "Fotobetrachter",
	"Play the film": "Film abspielen",
	"Previous day": "Vorheriger Tag",
	"Previous photo": "Vorheriges Foto",
	"Range not satisfiable": "Bereich nicht erfüllbar",
	"Remove from the list": "Aus der Liste entfernen",
	"Removed from the list.": "Aus der Liste entfernt.",
	"Revoke": "Widerrufen",
	"Revoke this link?": "Diesen Link widerrufen?",
	"See your memories": "Erinnerungen ansehen",
	"Send me a daily “On this day” notification when there are memories": "Täglich eine „An diesem Tag“-Benachrichtigung senden, wenn es Erinnerungen gibt",
	"Settings and daily notification": "Einstellungen und tägliche Benachrichtigung",
	"Share this film": "Diesen Film teilen",
	"Shared with Chronos for Nextcloud. The film plays from the server of the person who sent it.": "Geteilt mit Chronos für Nextcloud. Der Film wird vom Server der Person abgespielt, die ihn geschickt hat.",
	"Show %s again": "%s wieder anzeigen",
	"Show this day again": "Diesen Tag wieder zeigen",
	"Show “On this day” on the Chronos home page": "„An diesem Tag“ auf der Chronos-Startseite zeigen",
	"Switched off": "Abgeschaltet",
	"That password does not match.": "Dieses Passwort stimmt nicht.",
	"The film could not be loaded. Reload the page to try again.": "Der Film konnte nicht geladen werden. Lade die Seite neu und versuche es erneut.",
	"The link is ready.": "Der Link ist fertig.",
	"The link may have expired, been switched off or the film may have been removed. Ask the person who sent it for a new link.": "Der Link ist vielleicht abgelaufen oder abgeschaltet, oder der Film wurde entfernt. Bitte die Person, die ihn geschickt hat, um einen neuen Link.",
	"The link was revoked.": "Der Link wurde widerrufen.",
	"The link works for": "Der Link gilt für",
	"The links could not be loaded.": "Die Links konnten nicht geladen werden.",
	"The memories could not be loaded.": "Die Erinnerungen konnten nicht geladen werden.",
	"The shared film": "Der geteilte Film",
	"There are not enough memories of this day yet.": "Von diesem Tag gibt es noch nicht genug Erinnerungen.",
	"This date is not possible": "Dieses Datum ist nicht möglich",
	"This day is hidden from the card and the notification.": "Dieser Tag ist in der Karte und der Benachrichtigung ausgeblendet.",
	"This day is hidden.": "Dieser Tag ist ausgeblendet.",
	"This day is hidden. You can show it again in the settings of “On this day”.": "Dieser Tag ist ausgeblendet. In den Einstellungen von „An diesem Tag“ kannst du ihn wieder anzeigen.",
	"This day is shown again.": "Dieser Tag wird wieder angezeigt.",
	"This film is not available": "Dieser Film ist nicht verfügbar",
	"This film is not available any more. Ask the person who sent it for a new link.": "Dieser Film ist nicht mehr verfügbar. Bitte die Person, die ihn geschickt hat, um einen neuen Link.",
	"This film is protected by a password.": "Dieser Film ist durch ein Passwort geschützt.",
	"This link no longer works.": "Dieser Link funktioniert nicht mehr.",
	"This page needs JavaScript to play the film.": "Diese Seite braucht JavaScript, um den Film abzuspielen.",
	"This server cannot render videos, but you get a film you can watch in Chronos.": "Dieser Server kann keine Videos rendern, aber du bekommst einen Film, den du in Chronos ansehen kannst.",
	"Today": "Heute",
	"Too many attempts right now. Please wait a few minutes and try again.": "Gerade zu viele Versuche. Bitte warte ein paar Minuten und versuche es erneut.",
	"Until %s": "Bis %s",
	"Video": "Video",
	"Video from %s": "Video aus %s",
	"Visits used up": "Aufrufe aufgebraucht",
	"Watch the film": "Film ansehen",
	"Wrong password": "Falsches Passwort",
	"You can have at most 20 active links. Revoke one first.": "Du kannst höchstens 20 aktive Links haben. Widerrufe zuerst einen.",
	"The password must have at least 4 characters": "Das Passwort muss mindestens 4 Zeichen haben",
	"The password is too long": "Das Passwort ist zu lang",
	"in your time zone (%s)": "in deiner Zeitzone (%s)",
	"Something went wrong.": "Etwas ist schiefgelaufen.",
	"Saved": "Gespeichert",
	"Close": "Schließen",
	"Cancel": "Abbrechen",
	"Copied": "Kopiert",
	"Copy link": "Link kopieren",
	"(optional)": "(optional)",
	"Never expires": "Läuft nie ab",
	"Chronos": "Chronos",
}

IT = {
	"%s of %s active links used.": "%s di %s link attivi usati.",
	"%s of %s visits": "%s di %s visite",
	"1 day": "1 giorno",
	"A film for you": "Un film per te",
	"A film of this day": "Un film di questo giorno",
	"A film was shared with you": "È stato condiviso un film con te",
	"Active": "Attivo",
	"Also: %s": "Anche: %s",
	"Another film of yours is still being made.": "Un altro tuo film è ancora in preparazione.",
	"Anyone with the link can watch this film, without an account. Only the film is shared, nothing else from your files.": "Chiunque abbia il link può guardare questo film senza account. Si condivide solo il film, nient’altro dei tuoi file.",
	"At least 4 characters. Share it another way than the link.": "Almeno 4 caratteri. Condividila in modo diverso dal link.",
	"At most one notification a day, only if you have at least three photos or videos of this day in an earlier year. Chronos only reads its own index for this.": "Al massimo una notifica al giorno, solo se hai almeno tre foto o video di questo giorno in un anno passato. Chronos legge solo il proprio indice.",
	"Choose 1, 7 or 30 days, or no expiry": "Scegli 1, 7 o 30 giorni, oppure nessuna scadenza",
	"Choose a day": "Scegli un giorno",
	"Chronos picks the best of every year and renders it with music, in the background.": "Chronos sceglie il meglio di ogni anno e lo crea con la musica, in background.",
	"Chronos shows a year when it has at least %s photos or videos of the day, from the folders you chose.": "Chronos mostra un anno quando ha almeno %s foto o video del giorno, dalle cartelle che hai scelto.",
	"Create link": "Crea link",
	"Creating…": "Creazione…",
	"Do not show this day": "Non mostrare questo giorno",
	"Each time the film is started counts as one visit.": "Ogni avvio del film conta come una visita.",
	"Expired": "Scaduto",
	"Film not found": "Film non trovato",
	"Hidden days": "Giorni nascosti",
	"Hides %s from the card and the notification.": "Nasconde %s dalla scheda e dalla notifica.",
	"Limit of visits": "Limite di visite",
	"Link": "Link",
	"Link copied": "Link copiato",
	"Link not found": "Link non trovato",
	"Links of this film": "Link di questo film",
	"Loading…": "Caricamento…",
	"Make a film of this day": "Fai un film di questo giorno",
	"Making the film…": "Creazione del film…",
	"Memories of %s": "Ricordi del %s",
	"Never expires": "Non scade mai",
	"Next day": "Giorno successivo",
	"Next photo": "Foto successiva",
	"No connection. Please try again.": "Nessuna connessione. Riprova.",
	"No limit": "Nessun limite",
	"No links yet. Create one to send this film to someone.": "Ancora nessun link. Creane uno per inviare questo film a qualcuno.",
	"No memories to show for this day yet.": "Per questo giorno non ci sono ancora ricordi.",
	"Nobody can open the film with this link any more, right away. This cannot be undone.": "Nessuno potrà più aprire il film con questo link, subito. Non si può annullare.",
	"Not available": "Non disponibile",
	"Not this day": "Non questo giorno",
	"Nothing from this day yet.": "Ancora niente di questo giorno.",
	"Notify me at": "Avvisami alle",
	"On this day": "Un giorno come oggi",
	"Only a finished mp4 or webm film can be shared": "Si può condividere solo un film mp4 o webm finito",
	"Only a finished mp4 or webm film can be shared.": "Si può condividere solo un film mp4 o webm finito.",
	"Open your memories of this day": "Apri i tuoi ricordi di questo giorno",
	"Opening…": "Apertura…",
	"Password": "Password",
	"Photo from %s": "Foto del %s",
	"Photo viewer": "Visualizzatore di foto",
	"Play the film": "Guarda il film",
	"Previous day": "Giorno precedente",
	"Previous photo": "Foto precedente",
	"Range not satisfiable": "Intervallo non soddisfacibile",
	"Remove from the list": "Rimuovi dall’elenco",
	"Removed from the list.": "Rimosso dall’elenco.",
	"Revoke": "Revoca",
	"Revoke this link?": "Revocare questo link?",
	"See your memories": "Guarda i tuoi ricordi",
	"Send me a daily “On this day” notification when there are memories": "Inviami ogni giorno una notifica «Un giorno come oggi» quando ci sono ricordi",
	"Settings and daily notification": "Impostazioni e notifica giornaliera",
	"Share this film": "Condividi questo film",
	"Shared with Chronos for Nextcloud. The film plays from the server of the person who sent it.": "Condiviso con Chronos per Nextcloud. Il film viene riprodotto dal server di chi lo ha inviato.",
	"Show %s again": "Mostra di nuovo %s",
	"Show this day again": "Mostra di nuovo questo giorno",
	"Show “On this day” on the Chronos home page": "Mostra «Un giorno come oggi» nella home di Chronos",
	"Switched off": "Disattivato",
	"That password does not match.": "La password non è corretta.",
	"The film could not be loaded. Reload the page to try again.": "Non è stato possibile caricare il film. Ricarica la pagina e riprova.",
	"The link is ready.": "Il link è pronto.",
	"The link may have expired, been switched off or the film may have been removed. Ask the person who sent it for a new link.": "Il link potrebbe essere scaduto o disattivato, oppure il film è stato rimosso. Chiedi un nuovo link a chi te lo ha inviato.",
	"The link was revoked.": "Il link è stato revocato.",
	"The link works for": "Il link funziona per",
	"The links could not be loaded.": "Non è stato possibile caricare i link.",
	"The memories could not be loaded.": "Non è stato possibile caricare i ricordi.",
	"The shared film": "Il film condiviso",
	"There are not enough memories of this day yet.": "Di questo giorno non ci sono ancora abbastanza ricordi.",
	"This date is not possible": "Questa data non è possibile",
	"This day is hidden from the card and the notification.": "Questo giorno è nascosto dalla scheda e dalla notifica.",
	"This day is hidden.": "Questo giorno è nascosto.",
	"This day is hidden. You can show it again in the settings of “On this day”.": "Questo giorno è nascosto. Puoi mostrarlo di nuovo nelle impostazioni di «Un giorno come oggi».",
	"This day is shown again.": "Questo giorno viene di nuovo mostrato.",
	"This film is not available": "Questo film non è disponibile",
	"This film is not available any more. Ask the person who sent it for a new link.": "Questo film non è più disponibile. Chiedi un nuovo link a chi te lo ha inviato.",
	"This film is protected by a password.": "Questo film è protetto da una password.",
	"This link no longer works.": "Questo link non funziona più.",
	"This page needs JavaScript to play the film.": "Questa pagina richiede JavaScript per riprodurre il film.",
	"This server cannot render videos, but you get a film you can watch in Chronos.": "Questo server non può creare video, ma ottieni un film che puoi guardare in Chronos.",
	"Today": "Oggi",
	"Too many attempts right now. Please wait a few minutes and try again.": "Troppi tentativi al momento. Attendi qualche minuto e riprova.",
	"Until %s": "Fino al %s",
	"Video": "Video",
	"Video from %s": "Video del %s",
	"Visits used up": "Visite esaurite",
	"Watch the film": "Guarda il film",
	"Wrong password": "Password errata",
	"You can have at most 20 active links. Revoke one first.": "Puoi avere al massimo 20 link attivi. Revocane prima uno.",
	"The password must have at least 4 characters": "La password deve avere almeno 4 caratteri",
	"The password is too long": "La password è troppo lunga",
	"in your time zone (%s)": "nel tuo fuso orario (%s)",
	"Something went wrong.": "Qualcosa è andato storto.",
	"Saved": "Salvato",
	"Close": "Chiudi",
	"Cancel": "Annulla",
	"Copied": "Copiato",
	"Copy link": "Copia link",
	"(optional)": "(facoltativo)",
	"Never expires": "Non scade mai",
	"Chronos": "Chronos",
}

# singular -> (plural source, German, Italian)
PLURALS = {
	"%n photo or video": ("%n photos and videos", ["%n Foto oder Video", "%n Fotos und Videos"], ["%n foto o video", "%n foto e video"]),
	"%n photo or video from this day": ("%n photos and videos from this day", ["%n Foto oder Video von diesem Tag", "%n Fotos und Videos von diesem Tag"], ["%n foto o video di questo giorno", "%n foto e video di questo giorno"]),
	"%n visit": ("%n visits", ["%n Aufruf", "%n Aufrufe"], ["%n visita", "%n visite"]),
	"%n year": ("%n years", ["%n Jahr", "%n Jahre"], ["%n anno", "%n anni"]),
	"%n year ago": ("%n years ago", ["vor %n Jahr", "vor %n Jahren"], ["%n anno fa", "%n anni fa"]),
	"%n year ago today": ("%n years ago today", ["Heute vor %n Jahr", "Heute vor %n Jahren"], ["Oggi, %n anno fa", "Oggi, %n anni fa"]),
	"And %n more from this year": ("And %n more from this year", ["Und %n weiteres aus diesem Jahr", "Und %n weitere aus diesem Jahr"], ["E %n altro di quest’anno", "E altri %n di quest’anno"]),
	"On this day: memories from %n year": ("On this day: memories from %n different years", ["An diesem Tag: Erinnerungen aus %n Jahr", "An diesem Tag: Erinnerungen aus %n verschiedenen Jahren"], ["Un giorno come oggi: ricordi di %n anno", "Un giorno come oggi: ricordi di %n anni diversi"]),
	"You have %n photo or video from this day. Open them and make a film.": ("You have %n photos and videos from this day. Open them and make a film.", ["Du hast %n Foto oder Video von diesem Tag. Öffne sie und mach einen Film.", "Du hast %n Fotos und Videos von diesem Tag. Öffne sie und mach einen Film."], ["Hai %n foto o video di questo giorno. Aprili e fai un film.", "Hai %n foto e video di questo giorno. Aprili e fai un film."]),
	"%n day": ("%n days", ["%n Tag", "%n Tage"], ["%n giorno", "%n giorni"]),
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
