<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Controller;

use OCA\Chronos\AppInfo\Application;
use OCA\Chronos\Exception\SharePasswordException;
use OCA\Chronos\Exception\ShareUnavailableException;
use OCA\Chronos\FilmShare\ByteRange;
use OCA\Chronos\FilmShare\RangeStreamResponse;
use OCA\Chronos\Service\FilmShareService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IInitialStateService;
use OCP\IRequest;
use OCP\ISession;
use OCP\IURLGenerator;
use OCP\Util;

/**
 * The public side of "Share a film": a page, one POST that starts the film
 * and the video stream. All three are addressed by an unguessable token.
 *
 *  - #[PublicPage]: viewers have no account.
 *  - #[NoCSRFRequired] on the POST: the request takes no authority from a
 *    session. It acts through the token in the URL and its only effect is
 *    counting a view and handing out a ticket for a film the token already
 *    opens. A request token would only make the form fail after a session
 *    timeout on a phone.
 *  - #[AnonRateLimit] / #[UserRateLimit]: volume per IP (or per account).
 *  - #[BruteForceProtection]: wrong passwords are registered with the
 *    throttler, which slows down and finally blocks that address. Unknown,
 *    expired or revoked links are deliberately NOT counted (a 256 bit token
 *    cannot be guessed, and counting them would let one stale link lock out
 *    a whole office behind one address). Every response for an unusable
 *    link is identical.
 *  - Every response carries nosniff, no-store and noindex headers.
 */
class PublicFilmController extends Controller {
	public const ACTION = 'chronos-film';

	public function __construct(
		string $appName,
		IRequest $request,
		private FilmShareService $shares,
		private IInitialStateService $initialState,
		private IURLGenerator $urlGenerator,
		private ISession $session,
	) {
		parent::__construct($appName, $request);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 60, period: 600)]
	#[UserRateLimit(limit: 60, period: 600)]
	public function page(string $token): TemplateResponse {
		try {
			$info = $this->shares->publicInfo($token);
		} catch (ShareUnavailableException) {
			$response = new TemplateResponse(Application::APP_ID, 'film_unavailable', [], 'guest');
			$response->setStatus(Http::STATUS_NOT_FOUND);
			return self::harden($response);
		}

		$this->initialState->provideInitialState(Application::APP_ID, 'film', $info + [
			'startUrl' => $this->urlGenerator->linkToRoute(Application::APP_ID . '.publicFilm.start', ['token' => $token]),
		]);
		Util::addScript(Application::APP_ID, 'public');
		Util::addStyle(Application::APP_ID, 'public');
		Util::addStyle(Application::APP_ID, 'main');
		Util::addHeader('meta', ['name' => 'robots', 'content' => 'noindex, nofollow, noarchive']);
		Util::addHeader('meta', ['name' => 'referrer', 'content' => 'no-referrer']);
		return self::harden(new TemplateResponse(Application::APP_ID, 'film', [], 'guest'));
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 30, period: 3600)]
	#[UserRateLimit(limit: 30, period: 3600)]
	#[BruteForceProtection(action: self::ACTION)]
	public function start(string $token, ?string $password = null): DataResponse {
		try {
			$started = $this->shares->start($token, $password);
		} catch (ShareUnavailableException) {
			return self::harden(new DataResponse(['error' => 'Not available', 'code' => 'unavailable'], Http::STATUS_NOT_FOUND));
		} catch (SharePasswordException) {
			$response = new DataResponse(['error' => 'Wrong password', 'code' => 'password'], Http::STATUS_FORBIDDEN);
			$response->throttle(['action' => self::ACTION]);
			return self::harden($response);
		}
		return self::harden(new DataResponse([
			'title' => $started['title'],
			'src' => $this->urlGenerator->linkToRoute(Application::APP_ID . '.publicFilm.video', ['token' => $token]) . '?t=' . rawurlencode($started['ticket']),
		]));
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 600, period: 600)]
	#[UserRateLimit(limit: 600, period: 600)]
	public function video(string $token, string $t = ''): Response {
		// the stream is read-only: let parallel range requests of the player run side by side
		$this->session->close();
		try {
			$stream = $this->shares->stream($token, $t);
		} catch (ShareUnavailableException) {
			return self::harden(new DataResponse(['error' => 'Not available', 'code' => 'unavailable'], Http::STATUS_NOT_FOUND));
		}

		$size = $stream['size'];
		$range = ByteRange::parse($this->request->getHeader('Range') ?: null, $size);
		if ($range['type'] === ByteRange::UNSATISFIABLE) {
			$response = new DataResponse(['error' => 'Range not satisfiable'], Http::STATUS_REQUEST_RANGE_NOT_SATISFIABLE);
			$response->addHeader('Content-Range', 'bytes */' . $size);
			return self::harden($response);
		}
		return self::harden(new RangeStreamResponse(
			$stream['file'],
			$stream['mime'],
			$range['start'],
			$range['end'],
			$size,
			$range['type'] === ByteRange::PARTIAL,
		));
	}

	/**
	 * The headers of every public answer: no sniffing, no caches (shared or
	 * browser), no search engines, no referrer.
	 *
	 * @template T of Response
	 * @param T $response
	 * @return T
	 */
	private static function harden(Response $response): Response {
		$response->addHeader('X-Content-Type-Options', 'nosniff');
		$response->addHeader('Cache-Control', 'private, no-store');
		$response->addHeader('Pragma', 'no-cache');
		$response->addHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
		$response->addHeader('Referrer-Policy', 'no-referrer');
		return $response;
	}
}
