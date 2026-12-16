/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Minimal QR code encoder: byte mode, error correction level M, versions 1-14.
 * Written for Chronos (no third party code); enough for a link of a few
 * hundred characters. Follows ISO/IEC 18004: Reed-Solomon over GF(256) with
 * polynomial 0x11D, eight masks with the standard penalty rules.
 */

/** Error correction codewords per block, level M, index = version. */
const ECC_PER_BLOCK = [-1, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24]
/** Number of blocks, level M, index = version. */
const BLOCKS = [-1, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9]
export const QR_MAX_VERSION = 14
/** Level M format bits are 0b00. */
const FORMAT_LEVEL_M = 0

/**
 * @param version QR version 1..14
 */
function rawDataModules(version: number): number {
	let result = (16 * version + 128) * version + 64
	if (version >= 2) {
		const align = Math.floor(version / 7) + 2
		result -= (25 * align - 10) * align - 55
		if (version >= 7) {
			result -= 36
		}
	}
	return result
}

/**
 * @param version QR version 1..14
 */
function dataCodewords(version: number): number {
	return Math.floor(rawDataModules(version) / 8) - ECC_PER_BLOCK[version] * BLOCKS[version]
}

/**
 * @param version QR version 1..14
 */
function alignmentPositions(version: number): number[] {
	if (version === 1) {
		return []
	}
	const count = Math.floor(version / 7) + 2
	const size = version * 4 + 17
	const step = Math.ceil((version * 4 + 4) / (count * 2 - 2)) * 2
	const positions = [6]
	for (let pos = size - 7; positions.length < count; pos -= step) {
		positions.splice(1, 0, pos)
	}
	return positions
}

const EXP = new Uint8Array(512)
const LOG = new Uint8Array(256)
{
	let x = 1
	for (let i = 0; i < 255; i++) {
		EXP[i] = x
		LOG[x] = i
		x <<= 1
		if (x & 0x100) {
			x ^= 0x11d
		}
	}
	for (let i = 255; i < 512; i++) {
		EXP[i] = EXP[i - 255]
	}
}

/**
 * @param a first factor
 * @param b second factor
 */
function gfMul(a: number, b: number): number {
	return a === 0 || b === 0 ? 0 : EXP[LOG[a] + LOG[b]]
}

/**
 * Remainder of data(x) * x^degree divided by the generator polynomial.
 *
 * @param data message codewords
 * @param degree number of error correction codewords
 */
function reedSolomon(data: number[], degree: number): number[] {
	let generator = [1]
	for (let i = 0; i < degree; i++) {
		const next = new Array(generator.length + 1).fill(0)
		for (let j = 0; j < generator.length; j++) {
			next[j] ^= generator[j]
			next[j + 1] ^= gfMul(generator[j], EXP[i])
		}
		generator = next
	}
	const result = new Array(degree).fill(0)
	for (const byte of data) {
		const factor = byte ^ result.shift()
		result.push(0)
		for (let i = 0; i < degree; i++) {
			result[i] ^= gfMul(generator[i + 1], factor)
		}
	}
	return result
}

/**
 * @param bytes message
 * @param version QR version 1..14
 */
function buildCodewords(bytes: Uint8Array, version: number): number[] {
	const capacity = dataCodewords(version)
	const bits: number[] = []
	const push = (value: number, length: number) => {
		for (let i = length - 1; i >= 0; i--) {
			bits.push((value >>> i) & 1)
		}
	}
	push(0b0100, 4)
	push(bytes.length, version >= 10 ? 16 : 8)
	bytes.forEach((b) => push(b, 8))
	push(0, Math.min(4, capacity * 8 - bits.length))
	while (bits.length % 8 !== 0) {
		bits.push(0)
	}
	const data: number[] = []
	for (let i = 0; i < bits.length; i += 8) {
		data.push(parseInt(bits.slice(i, i + 8).join(''), 2))
	}
	for (let pad = 0xec; data.length < capacity; pad ^= 0xec ^ 0x11) {
		data.push(pad)
	}

	const blocks = BLOCKS[version]
	const ecc = ECC_PER_BLOCK[version]
	const rawCodewords = Math.floor(rawDataModules(version) / 8)
	const shortBlocks = blocks - (rawCodewords % blocks)
	const shortLength = Math.floor(rawCodewords / blocks) - ecc
	const dataBlocks: number[][] = []
	const eccBlocks: number[][] = []
	let offset = 0
	for (let i = 0; i < blocks; i++) {
		const length = shortLength + (i < shortBlocks ? 0 : 1)
		const block = data.slice(offset, offset + length)
		offset += length
		dataBlocks.push(block)
		eccBlocks.push(reedSolomon(block, ecc))
	}
	const out: number[] = []
	for (let i = 0; i <= shortLength; i++) {
		dataBlocks.forEach((block) => {
			if (i < block.length) {
				out.push(block[i])
			}
		})
	}
	for (let i = 0; i < ecc; i++) {
		eccBlocks.forEach((block) => out.push(block[i]))
	}
	return out
}

/**
 * @param data BCH input
 * @param poly generator polynomial
 * @param bits number of check bits
 */
function bch(data: number, poly: number, bits: number): number {
	let rem = data
	for (let i = 0; i < bits; i++) {
		rem = (rem << 1) ^ ((rem >>> (bits - 1)) * poly)
	}
	return rem & ((1 << bits) - 1)
}

/**
 * Encodes UTF-8 text. Returns a square matrix, `true` is a dark module.
 * Throws when the text does not fit into version 14 at level M (about 360 bytes).
 *
 * @param text what the code should contain
 */
export function encodeQr(text: string): boolean[][] {
	const bytes = new TextEncoder().encode(text)
	let version = 1
	while (version <= QR_MAX_VERSION && (4 + (version >= 10 ? 16 : 8) + bytes.length * 8) > dataCodewords(version) * 8) {
		version++
	}
	if (version > QR_MAX_VERSION) {
		throw new RangeError('Text too long for the QR code')
	}

	const size = version * 4 + 17
	const modules: boolean[][] = Array.from({ length: size }, () => new Array(size).fill(false))
	const reserved: boolean[][] = Array.from({ length: size }, () => new Array(size).fill(false))
	const set = (x: number, y: number, dark: boolean) => {
		if (x >= 0 && y >= 0 && x < size && y < size) {
			modules[y][x] = dark
			reserved[y][x] = true
		}
	}

	// Timing patterns
	for (let i = 0; i < size; i++) {
		set(6, i, i % 2 === 0)
		set(i, 6, i % 2 === 0)
	}
	// Finder patterns with separators
	for (const [cx, cy] of [[3, 3], [size - 4, 3], [3, size - 4]]) {
		for (let dy = -4; dy <= 4; dy++) {
			for (let dx = -4; dx <= 4; dx++) {
				const dist = Math.max(Math.abs(dx), Math.abs(dy))
				set(cx + dx, cy + dy, dist !== 2 && dist !== 4)
			}
		}
	}
	// Alignment patterns
	const align = alignmentPositions(version)
	align.forEach((ax, i) => {
		align.forEach((ay, j) => {
			if ((i === 0 && j === 0) || (i === 0 && j === align.length - 1) || (i === align.length - 1 && j === 0)) {
				return
			}
			for (let dy = -2; dy <= 2; dy++) {
				for (let dx = -2; dx <= 2; dx++) {
					set(ax + dx, ay + dy, Math.max(Math.abs(dx), Math.abs(dy)) !== 1)
				}
			}
		})
	})
	// Reserve format and version areas (filled in below)
	const drawFormat = (mask: number) => {
		const data = (FORMAT_LEVEL_M << 3) | mask
		const bitsValue = ((data << 10) | bch(data, 0x537, 10)) ^ 0x5412
		const bit = (i: number) => ((bitsValue >>> i) & 1) !== 0
		for (let i = 0; i <= 5; i++) {
			set(8, i, bit(i))
		}
		set(8, 7, bit(6))
		set(8, 8, bit(7))
		set(7, 8, bit(8))
		for (let i = 9; i < 15; i++) {
			set(14 - i, 8, bit(i))
		}
		for (let i = 0; i < 8; i++) {
			set(size - 1 - i, 8, bit(i))
		}
		for (let i = 8; i < 15; i++) {
			set(8, size - 15 + i, bit(i))
		}
		set(8, size - 8, true)
	}
	drawFormat(0)
	if (version >= 7) {
		const info = (version << 12) | bch(version, 0x1f25, 12)
		for (let i = 0; i < 18; i++) {
			const dark = ((info >>> i) & 1) !== 0
			const a = size - 11 + (i % 3)
			const b = Math.floor(i / 3)
			set(a, b, dark)
			set(b, a, dark)
		}
	}

	// Codewords in the zigzag order
	const codewords = buildCodewords(bytes, version)
	const dataBits: boolean[] = []
	codewords.forEach((cw) => {
		for (let i = 7; i >= 0; i--) {
			dataBits.push(((cw >>> i) & 1) !== 0)
		}
	})
	let bitIndex = 0
	for (let right = size - 1; right >= 1; right -= 2) {
		if (right === 6) {
			right = 5
		}
		for (let vert = 0; vert < size; vert++) {
			for (let j = 0; j < 2; j++) {
				const x = right - j
				const upward = ((right + 1) & 2) === 0
				const y = upward ? size - 1 - vert : vert
				if (!reserved[y][x] && bitIndex < dataBits.length) {
					modules[y][x] = dataBits[bitIndex++]
				}
			}
		}
	}

	// Pick the mask with the lowest penalty
	const maskFn = [
		(x: number, y: number) => (x + y) % 2 === 0,
		(_x: number, y: number) => y % 2 === 0,
		(x: number) => x % 3 === 0,
		(x: number, y: number) => (x + y) % 3 === 0,
		(x: number, y: number) => (Math.floor(x / 3) + Math.floor(y / 2)) % 2 === 0,
		(x: number, y: number) => ((x * y) % 2) + ((x * y) % 3) === 0,
		(x: number, y: number) => (((x * y) % 2) + ((x * y) % 3)) % 2 === 0,
		(x: number, y: number) => (((x + y) % 2) + ((x * y) % 3)) % 2 === 0,
	]
	let bestPenalty = Infinity
	let bestMatrix: boolean[][] = modules
	for (let mask = 0; mask < 8; mask++) {
		const candidate = modules.map((row, y) => row.map((dark, x) => (reserved[y][x] ? dark : dark !== maskFn[mask](x, y))))
		const saved = modules.map((row) => row.slice())
		candidate.forEach((row, y) => row.forEach((dark, x) => {
			modules[y][x] = dark
		}))
		drawFormat(mask)
		const penalty = penaltyScore(modules)
		if (penalty < bestPenalty) {
			bestPenalty = penalty
			bestMatrix = modules.map((row) => row.slice())
		}
		saved.forEach((row, y) => row.forEach((dark, x) => {
			modules[y][x] = dark
		}))
	}
	return bestMatrix
}

/**
 * @param m module matrix
 */
function penaltyScore(m: boolean[][]): number {
	const size = m.length
	let score = 0
	const runs = (line: boolean[]) => {
		let total = 0
		let run = 1
		for (let i = 1; i < size; i++) {
			if (line[i] === line[i - 1]) {
				run++
			} else {
				if (run >= 5) {
					total += run - 2
				}
				run = 1
			}
		}
		return total + (run >= 5 ? run - 2 : 0)
	}
	const finder = (line: boolean[]) => {
		let total = 0
		for (let i = 0; i + 11 <= size; i++) {
			const s = line.slice(i, i + 11).map((d) => (d ? 1 : 0)).join('')
			if (s === '10111010000' || s === '00001011101') {
				total += 40
			}
		}
		return total
	}
	for (let y = 0; y < size; y++) {
		const row = m[y]
		const col = m.map((r) => r[y])
		score += runs(row) + runs(col) + finder(row) + finder(col)
	}
	for (let y = 0; y < size - 1; y++) {
		for (let x = 0; x < size - 1; x++) {
			if (m[y][x] === m[y][x + 1] && m[y][x] === m[y + 1][x] && m[y][x] === m[y + 1][x + 1]) {
				score += 3
			}
		}
	}
	const dark = m.reduce((sum, row) => sum + row.filter(Boolean).length, 0)
	score += Math.floor(Math.abs(dark * 20 - size * size * 10) / (size * size)) * 10
	return score
}

/**
 * SVG path data for the dark modules (one rectangle per run), quiet zone not included.
 *
 * @param matrix result of encodeQr()
 */
export function qrPath(matrix: boolean[][]): string {
	const parts: string[] = []
	matrix.forEach((row, y) => {
		let x = 0
		while (x < row.length) {
			if (row[x]) {
				let end = x
				while (end < row.length && row[end]) {
					end++
				}
				parts.push(`M${x} ${y}h${end - x}v1h-${end - x}z`)
				x = end
			} else {
				x++
			}
		}
	})
	return parts.join('')
}
