#!/usr/bin/env python3
"""
Adds the mobile upload strings to l10n/{en,de,it}.{json,js}
without touching any other entry (add-only merge, existing translations win).

Run: python3 scripts/add-l10n-mobile-upload.py
"""
import json
import os

DE = {
	"Take a photo": "Foto aufnehmen",
	"Record a video": "Video aufnehmen",
	"Photos are resized on this device before upload to make sending faster.": "Fotos werden vor dem Hochladen auf diesem Gerät verkleinert, damit das Senden schneller geht.",
	"Preparing photos…": "Fotos werden vorbereitet…",
	"Preparing…": "Wird vorbereitet…",
}

IT = {
	"Take a photo": "Scatta una foto",
	"Record a video": "Registra un video",
	"Photos are resized on this device before upload to make sending faster.": "Le foto vengono ridimensionate su questo dispositivo prima del caricamento per inviarle più in fretta.",
	"Preparing photos…": "Preparazione delle foto…",
	"Preparing…": "Preparazione…",
}

ROOT = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'l10n')


def merge(locale: str) -> None:
	path = os.path.join(ROOT, locale + '.json')
	with open(path, encoding='utf-8') as handle:
		data = json.load(handle)
	tr = data['translations']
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
