/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Geometry of the journey chart: home in the middle, north up, the direction
 * true and the distance on a logarithmic scale, so a weekend trip and a long
 * haul flight both stay visible.
 */

export const EARTH_KM = 40075
export const CENTRE = 300
export const OUTER = 250
const INNER = 34
const NEAR_KM = 50
const SCALES = [200, 500, 1000, 2000, 5000, 10000, 20015]

export interface Journey {
	id: number
	name: string
	from: string
	to: string
	days: number
	count: number
	far: number
	bearing: number
	km: number
	stops: [number, number][]
	photos: number[]
}

export interface JourneyState {
	home: boolean
	located: number
	photos: number
	journeys: Journey[]
	total: number
	km: number
	days: number
	farthest: number | null
	longest: number | null
}

/**
 * @param far the farthest journey in km
 * @return the distance at the rim of the chart
 */
export function scaleFor(far: number): number {
	return SCALES.find((s) => s >= far) ?? SCALES[SCALES.length - 1]!
}

/**
 * @param km distance from home
 * @param max distance at the rim
 */
export function radius(km: number, max: number): number {
	if (km <= NEAR_KM) {
		return Math.max(0, km) / NEAR_KM * INNER
	}
	return INNER + (OUTER - INNER) * Math.min(1, Math.log(km / NEAR_KM) / Math.log(max / NEAR_KM))
}

/**
 * @param r distance from the centre of the chart
 * @param bearing compass degrees
 */
export function polar(r: number, bearing: number): { x: number, y: number } {
	const a = bearing * Math.PI / 180
	return {
		x: Math.round((CENTRE + r * Math.sin(a)) * 10) / 10,
		y: Math.round((CENTRE - r * Math.cos(a)) * 10) / 10,
	}
}

/**
 * The line of one journey: out from home, from stop to stop, and back.
 *
 * @param stops distance and bearing of every stop
 * @param max distance at the rim
 */
export function loop(stops: [number, number][], max: number): string {
	if (stops.length === 0) {
		return ''
	}
	const at = (r: number, bearing: number) => {
		const p = polar(r, bearing)
		return `${p.x} ${p.y}`
	}
	const round = (v: number) => Math.round(v * 10) / 10
	// stops that would sit on top of each other on the chart are drawn as one, the farther one
	const places: [number, number][] = []
	for (const stop of stops) {
		const at = polar(radius(stop[0], max), stop[1])
		const near = places.findIndex(([km, bearing]) => {
			const p = polar(radius(km, max), bearing)
			return Math.hypot(p.x - at.x, p.y - at.y) < 18
		})
		if (near === -1) {
			places.push(stop)
		} else if (stop[0] > places[near]![0]) {
			places[near] = stop
		}
	}
	const [firstKm, firstBearing] = places[0]!
	const [lastKm, lastBearing] = places[places.length - 1]!
	const first = radius(firstKm, max)
	const last = radius(lastKm, max)
	const out = at(first * 0.4, firstBearing - 16)
	const back = at(last * 0.4, lastBearing + 16)
	const home = `${CENTRE} ${CENTRE}`
	if (places.length === 1) {
		// one place: a petal
		return `M${home}C${out} ${at(first * 0.85, firstBearing - 7)} ${at(first, firstBearing)}`
			+ `C${at(last * 0.85, lastBearing + 7)} ${back} ${home}`
	}
	// several places: one smooth line through all of them (Catmull-Rom as Bezier)
	const middle = { x: CENTRE, y: CENTRE }
	const points = [middle, ...places.map(([km, bearing]) => polar(radius(km, max), bearing)), middle]
	let path = `M${home}`
	// a control point never reaches farther than a third of its piece, so the line cannot overshoot
	const handle = (from: { x: number, y: number }, dx: number, dy: number, length: number) => {
		const k = Math.min(1, length / 3 / (Math.hypot(dx, dy) || 1))
		return `${round(from.x + dx * k)} ${round(from.y + dy * k)}`
	}
	for (let i = 1; i < points.length; i++) {
		const a = points[Math.max(0, i - 2)]!
		const b = points[i - 1]!
		const c = points[i]!
		const d = points[Math.min(points.length - 1, i + 1)]!
		const length = Math.hypot(c.x - b.x, c.y - b.y)
		const leave = i === 1 ? out : handle(b, (c.x - a.x) / 6, (c.y - a.y) / 6, length)
		const arrive = i === points.length - 1 ? back : handle(c, (b.x - d.x) / 6, (b.y - d.y) / 6, length)
		path += `C${leave} ${arrive} ${c.x} ${c.y}`
	}
	return path
}

/**
 * The farthest stop of a journey, where its dot sits.
 *
 * @param journey one journey
 * @param max distance at the rim
 */
export function tip(journey: Journey, max: number): { x: number, y: number } {
	return polar(radius(journey.far, max), journey.bearing)
}

/**
 * @param bearing compass degrees
 * @return 0 (north) to 7 (northwest)
 */
export function sector(bearing: number): number {
	return Math.round((((bearing % 360) + 360) % 360) / 45) % 8
}

/**
 * @param index position of the year, oldest 0
 * @param years how many years there are
 * @return a colour from teal (long ago) over violet and rose to amber (newest)
 */
export function yearColour(index: number, years: number): string {
	const t = years < 2 ? 1 : index / (years - 1)
	const hue = Math.round((178 + 220 * t) % 360)
	return `hsl(${hue}, 82%, 70%)`
}

/**
 * @param km travelled
 * @return times around the Earth with one decimal, 0 when it is less than a tenth
 */
export function laps(km: number): number {
	return Math.floor(km / EARTH_KM * 10) / 10
}

/**
 * @param journeys newest first
 * @return the same journeys, grouped by the year they began
 */
export function byYear(journeys: Journey[]): { year: string, journeys: Journey[] }[] {
	const groups = new Map<string, Journey[]>()
	for (const journey of [...journeys].sort((a, b) => b.from.localeCompare(a.from))) {
		const year = journey.from.slice(0, 4)
		groups.set(year, [...(groups.get(year) ?? []), journey])
	}
	return [...groups].map(([year, list]) => ({ year, journeys: list }))
}
