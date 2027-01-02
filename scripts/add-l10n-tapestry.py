#!/usr/bin/env python3
"""Adds the strings of "Tapestry" (1.14.0) to l10n/{en,de,it}. Existing entries are kept.

Run: python3 scripts/add-l10n-tapestry.py
"""
import json
import os

# source: (German, Italian)
STRINGS = {
	"Tapestry": ("Wandteppich", "Arazzo"),
	"The colours of your life, woven from your photos: every row is a year, every thread a week in its real colours.": ("Die Farben deines Lebens, aus deinen Fotos gewebt: Jede Reihe ist ein Jahr, jeder Faden eine Woche in ihren echten Farben.", "I colori della tua vita, tessuti dalle tue foto: ogni riga è un anno, ogni filo una settimana nei suoi veri colori."),
	"Setting up the loom…": ("Der Webstuhl wird eingerichtet…", "Preparo il telaio…"),
	"Weeks woven": ("Gewebte Wochen", "Settimane tessute"),
	"Your tapestry. Arrow keys move by week and year.": ("Dein Wandteppich. Mit den Pfeiltasten gehst du wochen- und jahresweise.", "Il tuo arazzo. Con le frecce ti sposti di settimana e di anno."),
	"The warp is ready": ("Die Kettfäden sind gespannt", "L'ordito è pronto"),
	"Start weaving": ("Weben starten", "Inizia a tessere"),
	"Show the whole cloth": ("Ganzen Teppich zeigen", "Mostra tutto l'arazzo"),
	"Woven": ("Gewebt", "Tessuto"),
	"Photos, no colours yet": ("Fotos, noch ohne Farben", "Foto, ancora senza colori"),
	"No photos: bare warp": ("Keine Fotos: nackte Kettfäden", "Nessuna foto: ordito nudo"),
	"%s of %s photos read": ("%s von %s Fotos gelesen", "%s foto lette su %s"),
	"Continue weaving": ("Weiterweben", "Continua a tessere"),
	"Weave it again": ("Noch einmal weben", "Tessilo di nuovo"),
	"Preparing the poster…": ("Poster wird vorbereitet…", "Preparo il poster…"),
	"Your seasons": ("Deine Jahreszeiten", "Le tue stagioni"),
	"%s: show the weeks with this colour": ("%s: Wochen mit dieser Farbe zeigen", "%s: mostra le settimane con questo colore"),
	"The colours come from these %s of %s photos, from different days where possible.": ("Die Farben stammen aus diesen %s von %s Fotos, möglichst von verschiedenen Tagen.", "I colori vengono da queste %s foto su %s, di giorni diversi quando possibile."),
	"The colours come from these photos.": ("Die Farben stammen aus diesen Fotos.", "I colori vengono da queste foto."),
	"Open photo: %s": ("Foto öffnen: %s", "Apri la foto: %s"),
	"Open photo": ("Foto öffnen", "Apri la foto"),
	"red": ("Rot", "rosso"),
	"orange": ("Orange", "arancione"),
	"yellow": ("Gelb", "giallo"),
	"green": ("Grün", "verde"),
	"teal": ("Türkis", "turchese"),
	"blue": ("Blau", "blu"),
	"purple": ("Violett", "viola"),
	"pink": ("Rosa", "rosa"),
	"brown": ("Braun", "marrone"),
	"beige": ("Beige", "beige"),
	"white": ("Weiß", "bianco"),
	"grey": ("Grau", "grigio"),
	"black": ("Schwarz", "nero"),
	"Winter": ("Winter", "Inverno"),
	"Spring": ("Frühling", "Primavera"),
	"Summer": ("Sommer", "Estate"),
	"Autumn": ("Herbst", "Autunno"),
	"Bluest summer": ("Blauester Sommer", "L'estate più blu"),
	"%s blue": ("%s Blau", "%s di blu"),
	"Your year turns green": ("Dein Jahr wird grün", "Il tuo anno diventa verde"),
	"Brightest week": ("Hellste Woche", "La settimana più luminosa"),
	"Most colourful week": ("Farbigste Woche", "La settimana più colorata"),
	"Still to be woven": ("Wird noch gewebt", "Ancora da tessere"),
	"no colours yet": ("noch keine Farben", "ancora senza colori"),
}

# (singular, plural): (German forms, Italian forms)
PLURALS = {
	("Chronos takes the colours from a small preview of %n photo, on this server. You can stop at any time and go on later.", "Chronos takes the colours from small previews of %n photos, on this server. You can stop at any time and go on later."): (
		["Chronos nimmt die Farben aus einer kleinen Vorschau von %n Foto, auf diesem Server. Du kannst jederzeit anhalten und später weitermachen.", "Chronos nimmt die Farben aus kleinen Vorschauen von %n Fotos, auf diesem Server. Du kannst jederzeit anhalten und später weitermachen."],
		["Chronos prende i colori da una piccola anteprima di %n foto, su questo server. Puoi fermarti quando vuoi e riprendere più tardi.", "Chronos prende i colori da piccole anteprime di %n foto, su questo server. Puoi fermarti quando vuoi e riprendere più tardi."]),
	("%n photo has no readable preview and gave no colour.", "%n photos have no readable preview and gave no colour."): (
		["%n Foto hat keine lesbare Vorschau und gab keine Farbe.", "%n Fotos haben keine lesbare Vorschau und gaben keine Farbe."],
		["%n foto non ha un'anteprima leggibile e non ha dato colori.", "%n foto non hanno un'anteprima leggibile e non hanno dato colori."]),
	("%n photo is dated before 1900 or in the future and is not shown.", "%n photos are dated before 1900 or in the future and are not shown."): (
		["%n Foto ist vor 1900 oder in der Zukunft datiert und wird nicht gezeigt.", "%n Fotos sind vor 1900 oder in der Zukunft datiert und werden nicht gezeigt."],
		["%n foto ha una data prima del 1900 o nel futuro e non viene mostrata.", "%n foto hanno una data prima del 1900 o nel futuro e non vengono mostrate."]),
	("%n week woven from my photos", "%n weeks woven from my photos"): (
		["%n Woche, gewebt aus meinen Fotos", "%n Wochen, gewebt aus meinen Fotos"],
		["%n settimana tessuta dalle mie foto", "%n settimane tessute dalle mie foto"]),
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
	with open(path, 'w', encoding='utf-8') as handle:
		json.dump(data, handle, ensure_ascii=False, indent=4)
		handle.write('\n')
	rows = ['        %s: %s' % (json.dumps(k, ensure_ascii=False), json.dumps(v, ensure_ascii=False)) for k, v in data['translations'].items()]
	js = 'OC.L10N.register(\n    "chronos",\n    {\n' + ',\n'.join(rows) + '\n    },\n' + json.dumps(data['pluralForm']) + ');\n'
	with open(os.path.join(ROOT, locale + '.js'), 'w', encoding='utf-8') as handle:
		handle.write(js)


if __name__ == '__main__':
	for code in ('en', 'de', 'it'):
		merge(code)
		print('merged', code)
