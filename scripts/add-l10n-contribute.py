#!/usr/bin/env python3
"""
Adds the "Collect memories" strings to l10n/{en,de,it}.{json,js} without
touching any other entry (add-only merge, existing translations win).

Run: python3 scripts/add-l10n-contribute.py
"""
import json
import os

DE = {
	"A memory for": "Eine Erinnerung für",
	"a special day": "einen besonderen Tag",
	"%s is collecting memories. Leave a few words, a photo, or both. It only takes a minute.": "%s sammelt Erinnerungen. Hinterlasse ein paar Worte, ein Foto oder beides. Es dauert nur eine Minute.",
	"Your name": "Dein Name",
	"Your message": "Deine Nachricht",
	"(optional)": "(optional)",
	"Photos": "Fotos",
	"Choose photos": "Fotos auswählen",
	"Add more photos": "Weitere Fotos hinzufügen",
	"Up to %s photos, %s each": "Bis zu %s Fotos, je %s",
	"Preview of %s": "Vorschau von %s",
	"Remove %s": "%s entfernen",
	"You can find the password in your invitation.": "Das Passwort steht in deiner Einladung.",
	"Sending…": "Wird gesendet…",
	"Send my memory": "Erinnerung senden",
	"Only %s will see what you send. Nothing is published, and nothing about you is stored except your name, your message and your photos.": "Nur %s sieht, was du sendest. Nichts wird veröffentlicht, und außer deinem Namen, deiner Nachricht und deinen Fotos wird nichts über dich gespeichert.",
	"Thank you, %s!": "Danke, %s!",
	"Your memory was sent. It will be shown to %s, who decides what goes into the capsule.": "Deine Erinnerung wurde gesendet. %s bekommt sie zu sehen und entscheidet, was in die Kapsel kommt.",
	"Send another memory": "Weitere Erinnerung senden",
	"You can add up to %s photos.": "Du kannst bis zu %s Fotos hinzufügen.",
	"“%s” is larger than %s and was left out.": "„%s“ ist größer als %s und wurde ausgelassen.",
	"“%s” is not a photo and was left out.": "„%s“ ist kein Foto und wurde ausgelassen.",
	"“%s” is already in the list.": "„%s“ ist schon in der Liste.",
	"Please tell us your name.": "Bitte sag uns deinen Namen.",
	"The name is too long.": "Der Name ist zu lang.",
	"The message is too long.": "Die Nachricht ist zu lang.",
	"Write a message or add a photo.": "Schreibe eine Nachricht oder füge ein Foto hinzu.",
	"You can add up to 5 photos.": "Du kannst bis zu 5 Fotos hinzufügen.",
	"A photo is larger than 15 MB.": "Ein Foto ist größer als 15 MB.",
	"Only photos can be added (JPEG, PNG, WebP, GIF, HEIC).": "Es können nur Fotos hinzugefügt werden (JPEG, PNG, WebP, GIF, HEIC).",
	"A photo has too many pixels. Please choose a smaller one.": "Ein Foto hat zu viele Pixel. Bitte wähle ein kleineres.",
	"This memory box is full for now. Please tell the person who invited you.": "Die Erinnerungsbox ist im Moment voll. Bitte sag der Person Bescheid, die dich eingeladen hat.",
	"The memory box cannot take more photos right now. Please tell the person who invited you.": "Die Erinnerungsbox kann gerade keine weiteren Fotos aufnehmen. Bitte sag der Person Bescheid, die dich eingeladen hat.",
	"That password does not match.": "Das Passwort stimmt nicht.",
	"This link is no longer available.": "Dieser Link ist nicht mehr verfügbar.",
	"The upload did not work. Please try again.": "Der Upload hat nicht geklappt. Bitte versuche es noch einmal.",
	"No connection. Your message is still here, please try again.": "Keine Verbindung. Deine Nachricht ist noch da, bitte versuche es erneut.",
	"Too many attempts right now. Please wait a few minutes and try again.": "Gerade zu viele Versuche. Bitte warte ein paar Minuten und versuche es erneut.",
	"This link is no longer available": "Dieser Link ist nicht mehr verfügbar",
	"The memory box was closed or has expired. Ask the person who invited you for a new link.": "Die Erinnerungsbox wurde geschlossen oder ist abgelaufen. Frag die Person, die dich eingeladen hat, nach einem neuen Link.",
	"This page needs JavaScript to send a memory.": "Diese Seite braucht JavaScript, um eine Erinnerung zu senden.",
	"Collect memories": "Erinnerungen sammeln",
	"Friends and family can leave a message or photos through a link, without an account. You decide what goes into the capsule.": "Freunde und Familie können über einen Link, ohne Konto, eine Nachricht oder Fotos hinterlassen. Du entscheidest, was in die Kapsel kommt.",
	"The link is on": "Der Link ist an",
	"The link is off": "Der Link ist aus",
	"The link has expired. Turn it on again to get a new one.": "Der Link ist abgelaufen. Schalte ihn wieder an, um einen neuen zu bekommen.",
	"Turn it on to get a link you can send around.": "Schalte ihn an, um einen Link zum Weitergeben zu bekommen.",
	"Link for your guests": "Link für deine Gäste",
	"Copy link": "Link kopieren",
	"Copied": "Kopiert",
	"Link copied": "Link kopiert",
	"Valid until %s. Anyone who has the link can send a memory, nobody can read the capsule through it.": "Gültig bis %s. Jeder mit dem Link kann eine Erinnerung senden, aber niemand kann damit die Kapsel lesen.",
	"QR code of the link": "QR-Code des Links",
	"Save QR code": "QR-Code speichern",
	"Settings": "Einstellungen",
	"Link stays valid for": "Link bleibt gültig für",
	"Most memories waiting for review": "Höchstens so viele Erinnerungen zur Prüfung",
	"Password (optional)": "Passwort (optional)",
	"A password is set": "Ein Passwort ist gesetzt",
	"No password": "Kein Passwort",
	"Set password": "Passwort setzen",
	"Remove": "Entfernen",
	"Share the password separately, for example in the invitation. At least 4 characters.": "Gib das Passwort getrennt weiter, zum Beispiel in der Einladung. Mindestens 4 Zeichen.",
	"To review": "Zur Prüfung",
	"Nothing is waiting. New memories show up here, and you can approve or reject each one.": "Nichts wartet. Neue Erinnerungen erscheinen hier, und du kannst jede annehmen oder ablehnen.",
	"Photo %s from %s": "Foto %s von %s",
	"Approve": "Annehmen",
	"Reject": "Ablehnen",
	"Approved text is added to the letter under the sender’s name, approved photos become items of the capsule. You have to review everything before you can seal the capsule.": "Angenommener Text wird unter dem Namen des Absenders an den Brief angehängt, angenommene Fotos werden Elemente der Kapsel. Vor dem Versiegeln musst du alles geprüft haben.",
	"Turn the link off?": "Link ausschalten?",
	"Nobody can send memories through it anymore. Memories already waiting stay here for you to review.": "Über ihn kann niemand mehr Erinnerungen senden. Bereits wartende Erinnerungen bleiben zur Prüfung hier.",
	"Turn off": "Ausschalten",
	"Cancel": "Abbrechen",
	"Saved": "Gespeichert",
	"Added to the capsule": "Zur Kapsel hinzugefügt",
	"Reject this memory?": "Diese Erinnerung ablehnen?",
	"The message and the photos from %s are deleted for good.": "Die Nachricht und die Fotos von %s werden endgültig gelöscht.",
	"Delete": "Löschen",
	"Memory deleted": "Erinnerung gelöscht",
	"Something went wrong.": "Etwas ist schiefgelaufen.",
	"Loading…": "Lädt…",
	"Password": "Passwort",
	"New memory for “%s”": "Neue Erinnerung für „%s“",
	"Someone left a memory. Review it in the capsule before you seal it.": "Jemand hat eine Erinnerung hinterlassen. Prüfe sie in der Kapsel, bevor du sie versiegelst.",
	"Approve or reject the pending memories before sealing the capsule": "Nimm die wartenden Erinnerungen an oder lehne sie ab, bevor du die Kapsel versiegelst",
	"The password must have at least 4 characters": "Das Passwort muss mindestens 4 Zeichen haben",
	"The password is too long": "Das Passwort ist zu lang",
	"Memories can only be collected for a draft capsule": "Erinnerungen lassen sich nur für eine Kapsel im Entwurf sammeln",
	"Contribution not found": "Beitrag nicht gefunden",
	"Photo not found": "Foto nicht gefunden",
	"A capsule holds at most 200 items": "Eine Kapsel fasst höchstens 200 Elemente",
	"A sealed capsule is sealed": "Eine versiegelte Kapsel bleibt versiegelt",
}

IT = {
	"A memory for": "Un ricordo per",
	"a special day": "un giorno speciale",
	"%s is collecting memories. Leave a few words, a photo, or both. It only takes a minute.": "%s sta raccogliendo ricordi. Lascia due parole, una foto o entrambe. Basta un minuto.",
	"Your name": "Il tuo nome",
	"Your message": "Il tuo messaggio",
	"(optional)": "(facoltativo)",
	"Photos": "Foto",
	"Choose photos": "Scegli le foto",
	"Add more photos": "Aggiungi altre foto",
	"Up to %s photos, %s each": "Fino a %s foto, %s ciascuna",
	"Preview of %s": "Anteprima di %s",
	"Remove %s": "Rimuovi %s",
	"You can find the password in your invitation.": "La password è nel tuo invito.",
	"Sending…": "Invio in corso…",
	"Send my memory": "Invia il mio ricordo",
	"Only %s will see what you send. Nothing is published, and nothing about you is stored except your name, your message and your photos.": "Solo %s vedrà ciò che invii. Nulla viene pubblicato e di te non viene salvato altro che il tuo nome, il tuo messaggio e le tue foto.",
	"Thank you, %s!": "Grazie, %s!",
	"Your memory was sent. It will be shown to %s, who decides what goes into the capsule.": "Il tuo ricordo è stato inviato. Lo vedrà %s, che decide cosa entra nella capsula.",
	"Send another memory": "Invia un altro ricordo",
	"You can add up to %s photos.": "Puoi aggiungere fino a %s foto.",
	"“%s” is larger than %s and was left out.": "“%s” supera %s ed è stata esclusa.",
	"“%s” is not a photo and was left out.": "“%s” non è una foto ed è stata esclusa.",
	"“%s” is already in the list.": "“%s” è già nell’elenco.",
	"Please tell us your name.": "Dicci il tuo nome, per favore.",
	"The name is too long.": "Il nome è troppo lungo.",
	"The message is too long.": "Il messaggio è troppo lungo.",
	"Write a message or add a photo.": "Scrivi un messaggio o aggiungi una foto.",
	"You can add up to 5 photos.": "Puoi aggiungere fino a 5 foto.",
	"A photo is larger than 15 MB.": "Una foto supera i 15 MB.",
	"Only photos can be added (JPEG, PNG, WebP, GIF, HEIC).": "Si possono aggiungere solo foto (JPEG, PNG, WebP, GIF, HEIC).",
	"A photo has too many pixels. Please choose a smaller one.": "Una foto ha troppi pixel. Scegline una più piccola.",
	"This memory box is full for now. Please tell the person who invited you.": "La scatola dei ricordi è piena per ora. Avvisa la persona che ti ha invitato.",
	"The memory box cannot take more photos right now. Please tell the person who invited you.": "La scatola dei ricordi non può accettare altre foto in questo momento. Avvisa la persona che ti ha invitato.",
	"That password does not match.": "La password non corrisponde.",
	"This link is no longer available.": "Questo link non è più disponibile.",
	"The upload did not work. Please try again.": "Il caricamento non è riuscito. Riprova.",
	"No connection. Your message is still here, please try again.": "Nessuna connessione. Il tuo messaggio è ancora qui, riprova.",
	"Too many attempts right now. Please wait a few minutes and try again.": "Troppi tentativi in questo momento. Attendi qualche minuto e riprova.",
	"This link is no longer available": "Questo link non è più disponibile",
	"The memory box was closed or has expired. Ask the person who invited you for a new link.": "La scatola dei ricordi è stata chiusa o è scaduta. Chiedi un nuovo link a chi ti ha invitato.",
	"This page needs JavaScript to send a memory.": "Questa pagina richiede JavaScript per inviare un ricordo.",
	"Collect memories": "Raccogli ricordi",
	"Friends and family can leave a message or photos through a link, without an account. You decide what goes into the capsule.": "Amici e familiari possono lasciare un messaggio o delle foto tramite un link, senza account. Tu decidi cosa entra nella capsula.",
	"The link is on": "Il link è attivo",
	"The link is off": "Il link è disattivato",
	"The link has expired. Turn it on again to get a new one.": "Il link è scaduto. Riattivalo per ottenerne uno nuovo.",
	"Turn it on to get a link you can send around.": "Attivalo per ottenere un link da condividere.",
	"Link for your guests": "Link per i tuoi ospiti",
	"Copy link": "Copia il link",
	"Copied": "Copiato",
	"Link copied": "Link copiato",
	"Valid until %s. Anyone who has the link can send a memory, nobody can read the capsule through it.": "Valido fino al %s. Chiunque abbia il link può inviare un ricordo, ma nessuno può leggere la capsula con esso.",
	"QR code of the link": "Codice QR del link",
	"Save QR code": "Salva il codice QR",
	"Settings": "Impostazioni",
	"Link stays valid for": "Il link resta valido per",
	"Most memories waiting for review": "Massimo di ricordi in attesa di revisione",
	"Password (optional)": "Password (facoltativa)",
	"A password is set": "Una password è impostata",
	"No password": "Nessuna password",
	"Set password": "Imposta password",
	"Remove": "Rimuovi",
	"Share the password separately, for example in the invitation. At least 4 characters.": "Condividi la password a parte, ad esempio nell’invito. Almeno 4 caratteri.",
	"To review": "Da rivedere",
	"Nothing is waiting. New memories show up here, and you can approve or reject each one.": "Niente in attesa. I nuovi ricordi compaiono qui e puoi approvare o rifiutare ciascuno.",
	"Photo %s from %s": "Foto %s di %s",
	"Approve": "Approva",
	"Reject": "Rifiuta",
	"Approved text is added to the letter under the sender’s name, approved photos become items of the capsule. You have to review everything before you can seal the capsule.": "Il testo approvato viene aggiunto alla lettera con il nome di chi l’ha scritto, le foto approvate diventano elementi della capsula. Devi rivedere tutto prima di poter sigillare la capsula.",
	"Turn the link off?": "Disattivare il link?",
	"Nobody can send memories through it anymore. Memories already waiting stay here for you to review.": "Nessuno potrà più inviare ricordi tramite il link. I ricordi già in attesa restano qui da rivedere.",
	"Turn off": "Disattiva",
	"Cancel": "Annulla",
	"Saved": "Salvato",
	"Added to the capsule": "Aggiunto alla capsula",
	"Reject this memory?": "Rifiutare questo ricordo?",
	"The message and the photos from %s are deleted for good.": "Il messaggio e le foto di %s vengono eliminati per sempre.",
	"Delete": "Elimina",
	"Memory deleted": "Ricordo eliminato",
	"Something went wrong.": "Qualcosa è andato storto.",
	"Loading…": "Caricamento…",
	"Password": "Password",
	"New memory for “%s”": "Nuovo ricordo per “%s”",
	"Someone left a memory. Review it in the capsule before you seal it.": "Qualcuno ha lasciato un ricordo. Rivedilo nella capsula prima di sigillarla.",
	"Approve or reject the pending memories before sealing the capsule": "Approva o rifiuta i ricordi in attesa prima di sigillare la capsula",
	"The password must have at least 4 characters": "La password deve avere almeno 4 caratteri",
	"The password is too long": "La password è troppo lunga",
	"Memories can only be collected for a draft capsule": "I ricordi si possono raccogliere solo per una capsula in bozza",
	"Contribution not found": "Contributo non trovato",
	"Photo not found": "Foto non trovata",
	"A capsule holds at most 200 items": "Una capsula contiene al massimo 200 elementi",
	"A sealed capsule is sealed": "Una capsula sigillata resta sigillata",
}

# singular -> (plural source, German, Italian)
PLURALS = {
	"%n memory waiting": ("%n memories waiting", ("%n Erinnerung wartet", "%n Erinnerungen warten"), ("%n ricordo in attesa", "%n ricordi in attesa")),
	"%n day": ("%n days", ("%n Tag", "%n Tage"), ("%n giorno", "%n giorni")),
	"%n character left": ("%n characters left", ("%n Zeichen übrig", "%n Zeichen übrig"), ("%n carattere rimasto", "%n caratteri rimasti")),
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
