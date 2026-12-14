/*!
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * WebGL2 film compositor.
 *
 * The shader is deliberately boring: two textures, a cover fit, a ken-burns
 * transform and the grade from the storyboard. That is exactly the subset the
 * ffmpeg renderer implements with zoompan + curves, so preview and film agree.
 */

import type { Clip, Storyboard } from '@/types'

import { frameUrl } from '@/api/client'
import { easeValue } from '@/motion/tokens'

type Texture = {
	image: HTMLImageElement
	texture: WebGLTexture | null
	ready: boolean
	failed: boolean
	aspect: number
}

const VERTEX = `#version 300 es
in vec2 aPos;
out vec2 vUv;
void main() {
	vUv = aPos * 0.5 + 0.5;
	gl_Position = vec4(aPos, 0.0, 1.0);
}
`

const FRAGMENT = `#version 300 es
precision highp float;
in vec2 vUv;
out vec4 outColor;

uniform sampler2D uA;
uniform sampler2D uB;
uniform int uHasB;
uniform float uMix;
uniform float uCanvasAspect;
uniform float uAspectA;
uniform float uAspectB;
uniform vec3 uTransformA;
uniform vec3 uTransformB;
uniform float uVignette;
uniform float uWarmth;
uniform float uGrain;

float hash(vec2 p) {
	return fract(sin(dot(p, vec2(12.9898, 78.233))) * 43758.5453);
}

vec2 cover(vec2 uv, float imageAspect) {
	vec2 size = vec2(min(1.0, uCanvasAspect / imageAspect), min(1.0, imageAspect / uCanvasAspect));
	return (uv - 0.5) * size + 0.5;
}

vec4 sampleClip(sampler2D tex, vec2 uv, float imageAspect, vec3 transform) {
	vec2 p = cover(uv, imageAspect);
	p = (p - 0.5) / max(transform.x, 0.0001) + 0.5;
	p += transform.yz;
	vec4 color = texture(tex, clamp(p, 0.001, 0.999));
	float luma = dot(color.rgb, vec3(0.299, 0.587, 0.114));
	color.rgb = mix(color.rgb, color.rgb * vec3(1.06, 1.0, 0.92), uWarmth);
	color.rgb = mix(color.rgb, vec3(luma), 0.04);
	return color;
}

void main() {
	vec2 uv = vUv;
	vec4 color = sampleClip(uA, uv, uAspectA, uTransformA);
	if (uHasB == 1) {
		vec4 second = sampleClip(uB, uv, uAspectB, uTransformB);
		color = mix(color, second, uMix);
	}
	float d = distance(uv, vec2(0.5));
	color.rgb *= 1.0 - uVignette * smoothstep(0.32, 0.82, d);
	float grain = (hash(uv * 1200.0) - 0.5) * uGrain;
	color.rgb += grain;
	outColor = vec4(color.rgb, 1.0);
}
`

export class FilmCompositor {
	private gl: WebGL2RenderingContext | null = null
	private program: WebGLProgram | null = null
	private quad: WebGLBuffer | null = null
	private uniforms: Record<string, WebGLUniformLocation | null> = {}
	private textures = new Map<number, Texture>()
	private storyboard: Storyboard | null = null
	private startedAt = 0
	private frame = 0
	private playing = false
	private reduced = false
	private onTime?: (ms: number) => void
	private onEnd?: () => void

	constructor(private canvas: HTMLCanvasElement) {
		this.gl = canvas.getContext('webgl2', { antialias: true, alpha: false, powerPreference: 'low-power' })
		if (this.gl) {
			this.init()
		}
	}

	get available(): boolean {
		return this.gl !== null
	}

	setReducedMotion(value: boolean): void {
		this.reduced = value
	}

	get durationMs(): number {
		const clips = this.storyboard?.clips ?? []
		if (clips.length === 0) {
			return 0
		}
		const last = clips[clips.length - 1]
		return last.startMs + last.durationMs
	}

	setStoryboard(storyboard: Storyboard): void {
		this.stop()
		this.storyboard = storyboard
		if (this.gl && this.canvas.width !== storyboard.canvas.w) {
			this.canvas.width = storyboard.canvas.w
			this.canvas.height = storyboard.canvas.h
			this.gl.viewport(0, 0, this.canvas.width, this.canvas.height)
		}
		this.draw(0)
	}

	setTime(ms: number): void {
		this.draw(ms)
		this.onTime?.(ms)
	}

	play(fromMs = 0): void {
		if (!this.storyboard || this.playing) {
			return
		}
		this.playing = true
		this.startedAt = performance.now() - fromMs
		const tick = (): void => {
			if (!this.playing || !this.storyboard) {
				return
			}
			const elapsed = performance.now() - this.startedAt
			const duration = this.durationMs
			if (elapsed >= duration) {
				this.draw(duration)
				this.onTime?.(duration)
				this.stop()
				this.onEnd?.()
				return
			}
			this.draw(elapsed)
			this.onTime?.(elapsed)
			this.frame = requestAnimationFrame(tick)
		}
		this.frame = requestAnimationFrame(tick)
	}

	pause(): void {
		this.playing = false
		if (this.frame) {
			cancelAnimationFrame(this.frame)
			this.frame = 0
		}
	}

	stop(): void {
		this.pause()
	}

	destroy(): void {
		this.stop()
		this.textures.forEach((entry) => {
			if (entry.texture && this.gl) {
				this.gl.deleteTexture(entry.texture)
			}
		})
		this.textures.clear()
	}

	setHandlers(handlers: { onTime?: (ms: number) => void, onEnd?: () => void }): void {
		this.onTime = handlers.onTime
		this.onEnd = handlers.onEnd
	}

	private init(): void {
		const gl = this.gl
		if (!gl) {
			return
		}
		const compile = (type: number, source: string): WebGLShader | null => {
			const shader = gl.createShader(type)
			if (!shader) {
				return null
			}
			gl.shaderSource(shader, source)
			gl.compileShader(shader)
			if (!gl.getShaderParameter(shader, gl.COMPILE_STATUS)) {
				return null
			}
			return shader
		}
		const vertex = compile(gl.VERTEX_SHADER, VERTEX)
		const fragment = compile(gl.FRAGMENT_SHADER, FRAGMENT)
		if (!vertex || !fragment) {
			this.gl = null
			return
		}
		const program = gl.createProgram()
		if (!program) {
			this.gl = null
			return
		}
		gl.attachShader(program, vertex)
		gl.attachShader(program, fragment)
		gl.linkProgram(program)
		if (!gl.getProgramParameter(program, gl.LINK_STATUS)) {
			this.gl = null
			return
		}
		this.program = program
		gl.useProgram(program)

		this.quad = gl.createBuffer()
		gl.bindBuffer(gl.ARRAY_BUFFER, this.quad)
		gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 1, -1, -1, 1, 1, 1]), gl.STATIC_DRAW)
		const position = gl.getAttribLocation(program, 'aPos')
		gl.enableVertexAttribArray(position)
		gl.vertexAttribPointer(position, 2, gl.FLOAT, false, 0, 0)

		for (const name of ['uA', 'uB', 'uHasB', 'uMix', 'uCanvasAspect', 'uAspectA', 'uAspectB', 'uTransformA', 'uTransformB', 'uVignette', 'uWarmth', 'uGrain']) {
			this.uniforms[name] = gl.getUniformLocation(program, name)
		}
	}

	private textureFor(fileId: number): Texture {
		const cached = this.textures.get(fileId)
		if (cached) {
			return cached
		}
		const image = new Image()
		image.decoding = 'async'
		image.src = frameUrl(fileId, 1280, 720)
		const entry: Texture = { image, texture: null, ready: false, failed: false, aspect: 16 / 9 }
		image.onload = () => {
			entry.ready = true
			entry.aspect = image.naturalWidth / Math.max(1, image.naturalHeight)
			this.upload(entry)
		}
		image.onerror = () => {
			entry.failed = true
		}
		this.textures.set(fileId, entry)
		return entry
	}

	private upload(entry: Texture): void {
		const gl = this.gl
		if (!gl || entry.texture) {
			return
		}
		const texture = gl.createTexture()
		gl.bindTexture(gl.TEXTURE_2D, texture)
		gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE)
		gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE)
		gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR)
		gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR)
		gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, entry.image)
		entry.texture = texture
	}

	private draw(ms: number): void {
		const storyboard = this.storyboard
		if (!storyboard || storyboard.clips.length === 0) {
			this.clear()
			return
		}
		const clips = storyboard.clips
		let index = clips.findIndex((clip) => ms >= clip.startMs && ms < clip.startMs + clip.durationMs)
		if (index === -1) {
			index = ms < clips[0].startMs ? 0 : clips.length - 1
		}
		const current = clips[index]
		const previous = index > 0 ? clips[index - 1] : null
		const transition = current.transitionIn?.durationMs ?? 0
		const transitionStart = current.startMs
		const inTransition = previous !== null && transition > 0 && ms >= transitionStart && ms < transitionStart + transition
		const mix = inTransition ? Math.max(0, Math.min(1, (ms - transitionStart) / transition)) : 0

		const a = inTransition ? previous : current
		const b = inTransition ? current : null
		const localA = Math.max(0, ms - a.startMs) / Math.max(1, a.durationMs)
		const localB = b ? Math.max(0, ms - b.startMs) / Math.max(1, b.durationMs) : 0
		const transformA = this.transform(a, localA)
		const transformB = b ? this.transform(b, localB) : { scale: 1, x: 0, y: 0 }
		const entryA = this.textureFor(a.fileId)
		const entryB = b ? this.textureFor(b.fileId) : null

		if (!this.gl) {
			this.drawFallback(entryA.image, entryB?.image ?? null, mix, transformA, transformB, storyboard)
			return
		}
		const gl = this.gl
		gl.useProgram(this.program)
		gl.bindBuffer(gl.ARRAY_BUFFER, this.quad)

		gl.activeTexture(gl.TEXTURE0)
		gl.bindTexture(gl.TEXTURE_2D, entryA.texture ?? this.placeholder())
		gl.uniform1i(this.uniforms.uA, 0)
		gl.activeTexture(gl.TEXTURE1)
		gl.bindTexture(gl.TEXTURE_2D, entryB?.texture ?? this.placeholder())
		gl.uniform1i(this.uniforms.uB, 1)

		gl.uniform1i(this.uniforms.uHasB, b ? 1 : 0)
		gl.uniform1f(this.uniforms.uMix, mix)
		gl.uniform1f(this.uniforms.uCanvasAspect, this.canvas.width / Math.max(1, this.canvas.height))
		gl.uniform1f(this.uniforms.uAspectA, entryA.aspect)
		gl.uniform1f(this.uniforms.uAspectB, entryB?.aspect ?? 1)
		gl.uniform3f(this.uniforms.uTransformA, transformA.scale, transformA.x, transformA.y)
		gl.uniform3f(this.uniforms.uTransformB, transformB.scale, transformB.x, transformB.y)
		gl.uniform1f(this.uniforms.uVignette, storyboard.grade?.vignette ?? 0.12)
		gl.uniform1f(this.uniforms.uWarmth, storyboard.grade?.warmth ?? 0)
		gl.uniform1f(this.uniforms.uGrain, storyboard.grade?.grain ?? 0)
		gl.drawArrays(gl.TRIANGLE_STRIP, 0, 4)
	}

	private placeholder(): WebGLTexture | null {
		const gl = this.gl
		if (!gl) {
			return null
		}
		if (!this.textures.has(-1)) {
			const texture = gl.createTexture()
			gl.bindTexture(gl.TEXTURE_2D, texture)
			gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, 1, 1, 0, gl.RGBA, gl.UNSIGNED_BYTE, new Uint8Array([20, 21, 31, 255]))
			this.textures.set(-1, { image: new Image(), texture, ready: true, failed: false, aspect: 1 })
			return texture
		}
		return this.textures.get(-1)?.texture ?? null
	}

	private transform(clip: Clip, progress: number): { scale: number, x: number, y: number } {
		const eased = this.reduced ? 1 : easeValue(clip.motion?.ease ?? 'easeInOutCubic', progress)
		const from = clip.motion?.from ?? { x: 0.5, y: 0.5, scale: 1 }
		const to = clip.motion?.to ?? { x: 0.5, y: 0.5, scale: 1.1 }
		const scale = from.scale + (to.scale - from.scale) * eased
		const x = (from.x + (to.x - from.x) * eased) - 0.5
		const y = (from.y + (to.y - from.y) * eased) - 0.5
		return { scale, x: -x, y }
	}

	private clear(): void {
		const gl = this.gl
		if (!gl) {
			return
		}
		gl.clearColor(0.078, 0.082, 0.122, 1)
		gl.clear(gl.COLOR_BUFFER_BIT)
	}

	private drawFallback(
		imageA: HTMLImageElement,
		imageB: HTMLImageElement | null,
		mix: number,
		transformA: { scale: number, x: number, y: number },
		transformB: { scale: number, x: number, y: number },
		storyboard: Storyboard,
	): void {
		const ctx = this.canvas.getContext('2d')
		if (!ctx) {
			return
		}
		const { width, height } = this.canvas
		ctx.fillStyle = '#14151f'
		ctx.fillRect(0, 0, width, height)
		const paint = (image: HTMLImageElement, transform: typeof transformA): void => {
			if (!image.complete || image.naturalWidth === 0) {
				return
			}
			const scale = Math.max(width / image.naturalWidth, height / image.naturalHeight) * transform.scale
			const w = image.naturalWidth * scale
			const h = image.naturalHeight * scale
			ctx.drawImage(image, (width - w) / 2 + transform.x * width, (height - h) / 2 + transform.y * height, w, h)
		}
		ctx.globalAlpha = 1
		paint(imageA, transformA)
		if (imageB && mix > 0) {
			ctx.globalAlpha = mix
			paint(imageB, transformB)
			ctx.globalAlpha = 1
		}
		const vignette = storyboard.grade?.vignette ?? 0.12
		if (vignette > 0) {
			const gradient = ctx.createRadialGradient(width / 2, height / 2, width * 0.2, width / 2, height / 2, width * 0.75)
			gradient.addColorStop(0, 'rgba(0,0,0,0)')
			gradient.addColorStop(1, `rgba(0,0,0,${vignette})`)
			ctx.fillStyle = gradient
			ctx.fillRect(0, 0, width, height)
		}
	}
}
