<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chronos\Service;

use OCA\Chronos\Db\FilmLink;
use OCA\Chronos\Db\FilmLinkMapper;
use OCA\Chronos\Db\Project;
use OCA\Chronos\Db\ProjectMapper;
use OCA\Chronos\Exception\ShareUnavailableException;
use OCA\Chronos\Exception\SharePasswordException;
use OCA\Chronos\FilmShare\ShareRules;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\IConfig;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\Security\ICrypto;
use Psr\Log\LoggerInterface;

/**
 * "Share a film": a public link, without a login, to the rendered film of one project.
 *
 * Trust model
 *  - A link stores a project id, never a file id. Every request looks the film
 *    up again from the project (status "done", its own output file, owned by the
 *    link's owner, a video type), so a link can only ever serve the rendered
 *    film of its own project. The id of the file never comes from the client.
 *  - The token (256 bit, base64url) is the only credential of a viewer. Only its
 *    SHA-256 is used for the lookup (and compared again in constant time); a copy
 *    encrypted with the instance secret lets the owner copy the link again.
 *  - Every way a link can be unusable (unknown, revoked, expired, used up, film
 *    gone or not finished, owner disabled) raises the same exception.
 *  - A "view" is counted when the film is started (not when the page is opened,
 *    so link previews and crawlers do not use views up). The count and its limit
 *    are one atomic UPDATE.
 *  - Starting returns a ticket (HMAC of the link, expires after six hours) that
 *    the video address carries. The stream checks the link again on every request,
 *    so revoking or expiring takes effect at once, even in the middle of a film.
 */
class FilmShareService {
	/** Verified when a token does not exist, so a missing link and a wrong password take equally long. */
	private const DUMMY_HASH = '$argon2id$v=19$m=65536,t=4,p=1$dWdRc2k0LmFZQ0JTeS9hQw$xo/3YKxh8zZ03VusdsQsW67A7jH5MdVqL5OooAtxF8Q';
	/** Dead (revoked, expired, used up) links kept per owner for the list. */
	private const KEEP_DEAD = 30;

	public function __construct(
		private FilmLinkMapper $links,
		private ProjectMapper $projects,
		private IRootFolder $rootFolder,
		private ITimeFactory $time,
		private ICrypto $crypto,
		private IConfig $config,
		private IURLGenerator $urlGenerator,
		private IUserManager $userManager,
		private LoggerInterface $logger,
	) {
	}

	// ---------------------------------------------------------------- owner

	/**
	 * @return array{links: list<array<string, mixed>>, activeTotal: int, limit: int, shareable: bool}
	 */
	public function list(string $userId, int $projectId): array {
		$project = $this->ownedProject($userId, $projectId);
		$now = $this->time->getTime();
		$out = [];
		foreach ($this->links->findByProject($projectId, $userId) as $link) {
			$out[] = $this->clientArray($link, $now);
		}
		return [
			'links' => $out,
			'activeTotal' => $this->links->countActiveByOwner($userId, $now),
			'limit' => ShareRules::MAX_ACTIVE_PER_USER,
			'shareable' => $this->shareableFile($project) !== null,
		];
	}

	/**
	 * @return array<string, mixed> the new link, with its address
	 */
	public function create(string $userId, int $projectId, ?int $days, ?string $password, ?int $maxViews): array {
		$project = $this->ownedProject($userId, $projectId);
		if ($this->shareableFile($project) === null) {
			throw new \InvalidArgumentException('Only a finished mp4 or webm film can be shared');
		}
		$now = $this->time->getTime();
		$expiresAt = ShareRules::expiresAt($days ?? ShareRules::DEFAULT_DAYS, $now);
		$password = ShareRules::checkPassword($password);
		if ($this->links->countActiveByOwner($userId, $now) >= ShareRules::MAX_ACTIVE_PER_USER) {
			throw new \InvalidArgumentException('You can have at most ' . ShareRules::MAX_ACTIVE_PER_USER . ' active links. Revoke one first.');
		}
		$this->links->deleteDeadByOwner($userId, $now, self::KEEP_DEAD);

		$token = ShareRules::newToken();
		$link = new FilmLink();
		$link->setProjectId($projectId);
		$link->setOwnerId($userId);
		$link->setTokenHash(ShareRules::hashToken($token));
		$link->setTokenEnc($this->crypto->encrypt($token));
		$link->setPasswordHash($password !== null ? password_hash($password, PASSWORD_ARGON2ID) : null);
		$link->setEnabled(true);
		$link->setExpiresAt($expiresAt);
		$link->setMaxViews(ShareRules::normalizeMaxViews($maxViews));
		$link->setViews(0);
		$link->setLastViewAt(0);
		$link->setCreatedAt($now);
		$link = $this->links->insert($link);
		return $this->clientArray($link, $now);
	}

	/** Revoking removes the row: the address stops working at once and looks like one that never existed. */
	public function revoke(string $userId, int $projectId, int $linkId): void {
		$this->ownedProject($userId, $projectId);
		$link = $this->links->findOwned($linkId, $userId, $projectId);
		if ($link === null) {
			throw new ShareUnavailableException('Link not found');
		}
		$this->links->delete($link);
	}

	public function forgetProject(int $projectId): void {
		$this->links->deleteByProject($projectId);
	}

	public function forgetUser(string $userId): void {
		$this->links->deleteByOwner($userId);
	}

	// --------------------------------------------------------------- public

	/**
	 * What the page may know before anything is started.
	 *
	 * @return array{requiresPassword: bool, title: string}
	 * @throws ShareUnavailableException
	 */
	public function publicInfo(string $token): array {
		$link = $this->usable($token, true);
		$project = $this->playable($link)['project'];
		$locked = $link->getPasswordHash() !== null;
		return [
			'requiresPassword' => $locked,
			// the title of a protected film is part of what the password protects
			'title' => $locked ? '' : $project->getTitle(),
		];
	}

	/**
	 * Starts the film: checks the password, counts one view and hands out the stream ticket.
	 *
	 * @return array{title: string, ticket: string}
	 * @throws ShareUnavailableException
	 * @throws SharePasswordException
	 */
	public function start(string $token, ?string $password): array {
		try {
			$link = $this->usable($token, true);
			$project = $this->playable($link)['project'];
		} catch (ShareUnavailableException $e) {
			// same cost as a real password check
			password_verify((string)$password, self::DUMMY_HASH);
			throw $e;
		}
		$hash = $link->getPasswordHash();
		if ($hash !== null && ($password === null || $password === '' || !password_verify($password, $hash))) {
			throw new SharePasswordException('Wrong password');
		}
		$now = $this->time->getTime();
		if (!$this->links->registerView((int)$link->getId(), $now)) {
			throw new ShareUnavailableException('Not available');
		}
		return [
			'title' => $project->getTitle(),
			'ticket' => ShareRules::ticket($this->secret(), $link->getTokenHash(), $now),
		];
	}

	/**
	 * The file for the stream. Needs the ticket of an earlier start; the limit
	 * of views is not looked at (the view that opened the film was already counted).
	 *
	 * @return array{file: File, mime: string, size: int}
	 * @throws ShareUnavailableException
	 */
	public function stream(string $token, string $ticket): array {
		$link = $this->usable($token, false);
		if (!ShareRules::ticketValid($this->secret(), $link->getTokenHash(), $ticket, $this->time->getTime())) {
			throw new ShareUnavailableException('Not available');
		}
		$playable = $this->playable($link);
		return ['file' => $playable['file'], 'mime' => $playable['file']->getMimeType(), 'size' => (int)$playable['file']->getSize()];
	}

	/**
	 * @throws ShareUnavailableException for every unusable link, without saying why
	 */
	private function usable(string $token, bool $countViews): FilmLink {
		$unavailable = new ShareUnavailableException('Not available');
		if (!ShareRules::plausibleToken($token)) {
			throw $unavailable;
		}
		$hash = ShareRules::hashToken($token);
		$link = $this->links->findByTokenHash($hash);
		if ($link === null || !hash_equals($link->getTokenHash(), $hash)) {
			throw $unavailable;
		}
		$now = $this->time->getTime();
		$views = $countViews ? $link->getViews() : 0;
		if (!ShareRules::isActive($link->getEnabled() === true, $link->getExpiresAt(), $link->getMaxViews(), $views, $now)) {
			throw $unavailable;
		}
		return $link;
	}

	/**
	 * The one film this link may serve, looked up from the project.
	 *
	 * @return array{project: Project, file: File}
	 * @throws ShareUnavailableException
	 */
	private function playable(FilmLink $link): array {
		$unavailable = new ShareUnavailableException('Not available');
		$project = $this->projects->findById($link->getProjectId());
		if ($project === null || $project->getUserId() !== $link->getOwnerId()) {
			throw $unavailable;
		}
		$owner = $this->userManager->get($link->getOwnerId());
		if ($owner === null || !$owner->isEnabled()) {
			throw $unavailable;
		}
		$file = $this->shareableFile($project);
		if ($file === null) {
			throw $unavailable;
		}
		return ['project' => $project, 'file' => $file];
	}

	/** The rendered film of a finished project, or null when there is nothing safe to serve. */
	private function shareableFile(Project $project): ?File {
		$id = $project->getOutputFileId();
		if ($project->getStatus() !== 'done' || $id === null || (int)$id <= 0) {
			return null;
		}
		try {
			$node = $this->rootFolder->getUserFolder($project->getUserId())->getFirstNodeById((int)$id);
		} catch (\Throwable) {
			return null;
		}
		if (!$node instanceof File || !$node->isReadable() || !ShareRules::mimeAllowed($node->getMimeType())) {
			return null;
		}
		return $node;
	}

	private function ownedProject(string $userId, int $projectId): Project {
		$project = $this->projects->findByIdAndUser($projectId, $userId);
		if ($project === null) {
			throw new ShareUnavailableException('Film not found');
		}
		return $project;
	}

	private function secret(): string {
		return $this->config->getSystemValueString('secret', '');
	}

	/**
	 * @return array<string, mixed>
	 */
	private function clientArray(FilmLink $link, int $now): array {
		$url = null;
		if ($link->getTokenEnc() !== null) {
			try {
				$url = $this->urlGenerator->linkToRouteAbsolute('chronos.publicFilm.page', ['token' => $this->crypto->decrypt($link->getTokenEnc())]);
			} catch (\Throwable $e) {
				$this->logger->debug('Chronos: Could not read a share token: ' . $e->getMessage());
			}
		}
		$state = $link->state($now);
		return [
			'id' => (int)$link->getId(),
			'url' => $state === 'active' ? $url : null,
			'state' => $state,
			'createdAt' => $link->getCreatedAt(),
			'expiresAt' => $link->getExpiresAt(),
			'maxViews' => $link->getMaxViews(),
			'views' => $link->getViews(),
			'lastViewAt' => $link->getLastViewAt(),
			'hasPassword' => $link->getPasswordHash() !== null,
		];
	}
}
