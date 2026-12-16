/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Phone photos are often 12–48 megapixels and several megabytes. They are
 * re-encoded on the server anyway, so shrinking them on the device before the
 * upload makes sending much faster without changing what the owner sees.
 * Videos are never touched here; they are streamed to the vault as recorded.
 */

export const MAX_PHOTO_EDGE = 2560
export const PHOTO_JPEG_QUALITY = 0.86
const RECOMPRESS_ABOVE_BYTES = 1_200_000

interface NamedFile {
	name: string
	type: string
}

/**
 * Only types we can draw on a canvas are worth decoding. PNG and GIF keep
 * their transparency/animation untouched and pass through unchanged.
 *
 * @param file picked file (name and type are enough)
 */
export function isOptimizablePhoto(file: NamedFile): boolean {
	const type = file.type.toLowerCase()
	if (type === 'image/jpeg' || type === 'image/heic' || type === 'image/heif' || type === 'image/webp') {
		return true
	}
	return type === '' && /\.(jpe?g|heic|heif|webp)$/i.test(file.name)
}

/**
 * Fits a photo within maxEdge on its longest side, never enlarging it.
 *
 * @param width source width in pixels
 * @param height source height in pixels
 * @param maxEdge longest allowed side
 */
export function fitDimensions(width: number, height: number, maxEdge = MAX_PHOTO_EDGE): { width: number, height: number } {
	if (width <= 0 || height <= 0) {
		return { width, height }
	}
	const scale = Math.max(width, height) / maxEdge
	if (scale <= 1) {
		return { width, height }
	}
	return {
		width: Math.max(1, Math.round(width / scale)),
		height: Math.max(1, Math.round(height / scale)),
	}
}

/**
 * Shrinks a phone photo to a JPEG that is quicker to send. Anything the
 * browser cannot decode (some HEIC builds, unusual files) is returned as-is,
 * and the original wins whenever the re-encoded file would not be smaller.
 *
 * @param file original picked photo
 */
export async function optimizePhoto(file: File): Promise<File> {
	if (!isOptimizablePhoto(file) || typeof document === 'undefined') {
		return file
	}
	let source: ImageBitmap | HTMLImageElement | null = null
	let objectUrl: string | null = null
	let closeBitmap = false
	try {
		if (typeof createImageBitmap === 'function') {
			const bitmap = await createImageBitmap(file)
			source = bitmap
			closeBitmap = true
		} else {
			objectUrl = URL.createObjectURL(file)
			const image = new Image()
			image.decoding = 'async'
			await new Promise<void>((resolve, reject) => {
				image.onload = () => resolve()
				image.onerror = () => reject(new Error('cannot decode image'))
				image.src = objectUrl as string
			})
			source = image
		}

		const width = source.width
		const height = source.height
		const target = fitDimensions(width, height)
		const resized = target.width !== width || target.height !== height
		if (!resized && file.size <= RECOMPRESS_ABOVE_BYTES) {
			return file
		}

		const canvas = document.createElement('canvas')
		canvas.width = target.width
		canvas.height = target.height
		const context = canvas.getContext('2d')
		if (!context) {
			return file
		}
		context.imageSmoothingEnabled = true
		context.imageSmoothingQuality = 'high'
		context.fillStyle = '#ffffff'
		context.fillRect(0, 0, target.width, target.height)
		context.drawImage(source, 0, 0, target.width, target.height)

		const blob = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, 'image/jpeg', PHOTO_JPEG_QUALITY))
		if (!blob || blob.size >= file.size) {
			return file
		}
		const base = file.name.replace(/\.[^./\\]+$/, '') || 'photo'
		return new File([blob], base + '.jpg', { type: 'image/jpeg', lastModified: file.lastModified })
	} catch {
		return file
	} finally {
		if (closeBitmap && source && 'close' in source) {
			source.close()
		}
		if (objectUrl !== null) {
			URL.revokeObjectURL(objectUrl)
		}
	}
}
