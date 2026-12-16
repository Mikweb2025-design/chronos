#!/usr/bin/env python3
"""
Adds the richer occasion theme strings (taglines, blurbs, picker copy) to
l10n/{en,de,it}.{json,js} without touching existing entries.

Run: python3 scripts/add-l10n-occasions-v2.py
"""
import json
import os

STRINGS = {
	"Choose a theme: colours, ornaments and ceremony animation follow the occasion.": {
		"en": "Choose a theme: colours, ornaments and ceremony animation follow the occasion.",
		"de": "Wähle ein Thema: Farben, Ornamente und Zeremonien-Animation richten sich nach dem Anlass.",
		"it": "Scegli un tema: colori, ornamenti e animazione della cerimonia seguono l’occasione.",
	},
	"%s theme": {
		"en": "%s theme",
		"de": "Thema %s",
		"it": "Tema %s",
	},
	"For words that should arrive at exactly the right moment.": {
		"en": "For words that should arrive at exactly the right moment.",
		"de": "Für Worte, die genau im richtigen Moment ankommen sollen.",
		"it": "Per parole che devono arrivare al momento giusto.",
	},
	"For the vows, the tears and every dance of the big day.": {
		"en": "For the vows, the tears and every dance of the big day.",
		"de": "Für die Schwüre, die Tränen und jeden Tanz des großen Tages.",
		"it": "Per le promesse, le lacrime e ogni ballo del grande giorno.",
	},
	"For a first light, a name and a blessing to keep.": {
		"en": "For a first light, a name and a blessing to keep.",
		"de": "Für ein erstes Licht, einen Namen und einen Segen zum Bewahren.",
		"it": "Per una prima luce, un nome e una benedizione da custodire.",
	},
	"For all the years behind you and the ones still to come.": {
		"en": "For all the years behind you and the ones still to come.",
		"de": "Für all die Jahre hinter euch und die, die noch kommen.",
		"it": "Per tutti gli anni alle spalle e quelli che verranno.",
	},
	"For the wishes, the cake and the year ahead.": {
		"en": "For the wishes, the cake and the year ahead.",
		"de": "Für die Wünsche, die Torte und das Jahr, das vor euch liegt.",
		"it": "Per gli auguri, la torta e l’anno che verrà.",
	},
	"For the late nights, the cap toss and the road ahead.": {
		"en": "For the late nights, the cap toss and the road ahead.",
		"de": "Für die langen Nächte, den Hutschwurf und den Weg nach vorn.",
		"it": "Per le notti lunghe, il lancio del tocco e la strada davanti.",
	},
	"Warm amber, timeless": {
		"en": "Warm amber, timeless",
		"de": "Warmes Amber, zeitlos",
		"it": "Ambra calda, senza tempo",
	},
	"Blush, rings, rose petals": {
		"en": "Blush, rings, rose petals",
		"de": "Rosé, Ringe, Rosenblätter",
		"it": "Rosa cipria, anelli, petali di rosa",
	},
	"Sky blue, dove, still water": {
		"en": "Sky blue, dove, still water",
		"de": "Himmelblau, Taube, stilles Wasser",
		"it": "Azzurro cielo, colomba, acqua quieta",
	},
	"Gold, infinity, starlight": {
		"en": "Gold, infinity, starlight",
		"de": "Gold, Unendlichkeit, Sternenlicht",
		"it": "Oro, infinito, luce di stelle",
	},
	"Coral, balloons, confetti": {
		"en": "Coral, balloons, confetti",
		"de": "Koralle, Luftballons, Konfetti",
		"it": "Corallo, palloncini, coriandoli",
	},
	"Mint, laurel, cap toss": {
		"en": "Mint, laurel, cap toss",
		"de": "Minze, Lorbeer, Hutschwurf",
		"it": "Menta, alloro, lancio del tocco",
	},
}

ROOT = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'l10n')


def merge(locale: str) -> None:
	path = os.path.join(ROOT, locale + '.json')
	with open(path, encoding='utf-8') as handle:
		data = json.load(handle)
	tr = data['translations']
	for source, values in STRINGS.items():
		if source not in tr:
			tr[source] = values[locale]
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
