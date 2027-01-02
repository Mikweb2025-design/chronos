<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chronos contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

return [
	'routes' => [
		['name' => 'page#index', 'url' => '/', 'verb' => 'GET'],
		['name' => 'page#films', 'url' => '/films', 'verb' => 'GET'],
		['name' => 'page#timelapse', 'url' => '/timelapse', 'verb' => 'GET'],
		['name' => 'page#capsules', 'url' => '/capsules', 'verb' => 'GET'],
		['name' => 'publicCapsule#page', 'url' => '/s/{token}', 'verb' => 'GET'],
		['name' => 'publicCapsule#downloadFile', 'url' => '/s/{token}/items/{itemId}', 'verb' => 'GET'],
		['name' => 'publicContribute#page', 'url' => '/contribute/{token}', 'verb' => 'GET'],
		['name' => 'publicContribute#submit', 'url' => '/contribute/{token}', 'verb' => 'POST'],
		['name' => 'publicFilm#page', 'url' => '/f/{token}', 'verb' => 'GET'],
		['name' => 'publicFilm#start', 'url' => '/f/{token}/start', 'verb' => 'POST'],
		['name' => 'publicFilm#video', 'url' => '/f/{token}/video', 'verb' => 'GET'],
		['name' => 'contribution#photo', 'url' => '/contributions/{id}/{contribId}/{index}', 'verb' => 'GET', 'requirements' => ['id' => '\d+', 'contribId' => '\d+', 'index' => '\d+']],
		['name' => 'capsule#downloadFile', 'url' => '/download/{id}/{itemId}', 'verb' => 'GET'],
		['name' => 'stream#frame', 'url' => '/api/stream/{fileId}/frame', 'verb' => 'GET'],
		['name' => 'stream#file', 'url' => '/api/stream/{fileId}', 'verb' => 'GET'],
		['name' => 'stream#music', 'url' => '/api/stream/music/{file}', 'verb' => 'GET'],
		['name' => 'settings#saveAdmin', 'url' => '/admin', 'verb' => 'POST'],
		['name' => 'settings#savePersonal', 'url' => '/personal', 'verb' => 'POST'],
	],
	'ocs' => [
		// Capabilities & settings
		['name' => 'capabilities#index', 'url' => '/api/v1/capabilities', 'verb' => 'GET'],
		['name' => 'capabilities#settings', 'url' => '/api/v1/settings', 'verb' => 'GET'],
		['name' => 'capabilities#saveSettings', 'url' => '/api/v1/settings', 'verb' => 'POST'],

		// Media index
		['name' => 'index#status', 'url' => '/api/v1/index/status', 'verb' => 'GET'],
		['name' => 'index#rebuild', 'url' => '/api/v1/index/rebuild', 'verb' => 'POST'],
		['name' => 'index#folders', 'url' => '/api/v1/index/folders', 'verb' => 'GET'],
		['name' => 'index#saveFolders', 'url' => '/api/v1/index/folders', 'verb' => 'PUT'],
		['name' => 'index#people', 'url' => '/api/v1/people', 'verb' => 'GET'],
		['name' => 'index#albums', 'url' => '/api/v1/albums', 'verb' => 'GET'],
		['name' => 'index#tracks', 'url' => '/api/v1/music', 'verb' => 'GET'],
		['name' => 'index#contacts', 'url' => '/api/v1/contacts', 'verb' => 'GET'],

		// Media helpers
		['name' => 'media#frame', 'url' => '/api/v1/media/{fileId}/frame', 'verb' => 'GET'],
		['name' => 'media#highlights', 'url' => '/api/v1/media/highlights', 'verb' => 'GET'],
		['name' => 'media#candidates', 'url' => '/api/v1/media/candidates', 'verb' => 'GET'],
		['name' => 'media#searchFiles', 'url' => '/api/v1/files/search', 'verb' => 'GET'],
		['name' => 'media#file', 'url' => '/api/v1/files/{fileId}', 'verb' => 'GET'],
		['name' => 'media#music', 'url' => '/api/v1/music/{file}', 'verb' => 'GET'],

		// Projects (films & timelapses)
		['name' => 'project#index', 'url' => '/api/v1/projects', 'verb' => 'GET'],
		['name' => 'project#create', 'url' => '/api/v1/projects', 'verb' => 'POST'],
		['name' => 'project#show', 'url' => '/api/v1/projects/{id}', 'verb' => 'GET'],
		['name' => 'project#update', 'url' => '/api/v1/projects/{id}', 'verb' => 'PATCH'],
		['name' => 'project#update', 'url' => '/api/v1/projects/{id}', 'verb' => 'PUT', 'postfix' => 'put'],
		['name' => 'project#destroy', 'url' => '/api/v1/projects/{id}', 'verb' => 'DELETE'],
		['name' => 'project#render', 'url' => '/api/v1/projects/{id}/render', 'verb' => 'POST'],
		['name' => 'project#progress', 'url' => '/api/v1/projects/{id}/progress', 'verb' => 'GET'],
		['name' => 'project#cancel', 'url' => '/api/v1/projects/{id}/cancel', 'verb' => 'POST'],
		['name' => 'project#rescue', 'url' => '/api/v1/projects/{id}/rescue', 'verb' => 'POST'],

		// Year in review (automatic yearly film)
		['name' => 'yearFilm#state', 'url' => '/api/v1/yearfilm', 'verb' => 'GET'],
		['name' => 'yearFilm#save', 'url' => '/api/v1/yearfilm', 'verb' => 'PUT'],
		['name' => 'yearFilm#skip', 'url' => '/api/v1/yearfilm/skip', 'verb' => 'POST'],
		['name' => 'yearFilm#generate', 'url' => '/api/v1/yearfilm/generate', 'verb' => 'POST'],

		// Memory calendar (a year of memories by day)
		['name' => 'calendar#show', 'url' => '/api/v1/calendar', 'verb' => 'GET'],

		// Then & now (the same place years apart)
		['name' => 'thenNow#index', 'url' => '/api/v1/thennow', 'verb' => 'GET'],
		['name' => 'thenNow#look', 'url' => '/api/v1/thennow/look', 'verb' => 'POST'],
		['name' => 'thenNow#add', 'url' => '/api/v1/thennow/pairs', 'verb' => 'POST'],
		['name' => 'thenNow#dismiss', 'url' => '/api/v1/thennow/dismiss', 'verb' => 'POST'],
		['name' => 'thenNow#restore', 'url' => '/api/v1/thennow/restore', 'verb' => 'POST'],
		['name' => 'thenNow#align', 'url' => '/api/v1/thennow/align', 'verb' => 'PUT'],
		['name' => 'thenNow#save', 'url' => '/api/v1/thennow/save', 'verb' => 'POST'],

		// Traditions (what comes back every year)
		['name' => 'tradition#index', 'url' => '/api/v1/traditions', 'verb' => 'GET'],
		['name' => 'tradition#restore', 'url' => '/api/v1/traditions/restore', 'verb' => 'POST'],
		['name' => 'tradition#hide', 'url' => '/api/v1/traditions/{id}/hide', 'verb' => 'POST', 'requirements' => ['id' => '\d+']],
		['name' => 'tradition#rename', 'url' => '/api/v1/traditions/{id}/name', 'verb' => 'PUT', 'requirements' => ['id' => '\d+']],
		['name' => 'tradition#film', 'url' => '/api/v1/traditions/{id}/film', 'verb' => 'POST', 'requirements' => ['id' => '\d+']],

		// Life in weeks
		['name' => 'week#index', 'url' => '/api/v1/weeks', 'verb' => 'GET'],
		['name' => 'week#paint', 'url' => '/api/v1/weeks/paint', 'verb' => 'POST'],
		['name' => 'week#birthday', 'url' => '/api/v1/weeks/birthday', 'verb' => 'PUT'],
		['name' => 'week#show', 'url' => '/api/v1/weeks/{cell}', 'verb' => 'GET', 'requirements' => ['cell' => '\d+']],
		['name' => 'week#film', 'url' => '/api/v1/weeks/{cell}/film', 'verb' => 'POST', 'requirements' => ['cell' => '\d+']],

		// One day (every photo on one 24 hour clock)
		['name' => 'oneDay#index', 'url' => '/api/v1/oneday', 'verb' => 'GET'],
		['name' => 'oneDay#film', 'url' => '/api/v1/oneday/film', 'verb' => 'POST'],

		// Journeys (every time away from home)
		['name' => 'journey#index', 'url' => '/api/v1/journeys', 'verb' => 'GET'],
		['name' => 'journey#film', 'url' => '/api/v1/journeys/{id}/film', 'verb' => 'POST', 'requirements' => ['id' => '\d+']],

		// Tapestry (the colours of every week, woven year by year)
		['name' => 'tapestry#index', 'url' => '/api/v1/tapestry', 'verb' => 'GET'],
		['name' => 'tapestry#weave', 'url' => '/api/v1/tapestry/weave', 'verb' => 'POST'],
		['name' => 'tapestry#show', 'url' => '/api/v1/tapestry/{cell}', 'verb' => 'GET', 'requirements' => ['cell' => '\d+']],

		// On this day
		['name' => 'onThisDay#show', 'url' => '/api/v1/onthisday', 'verb' => 'GET'],
		['name' => 'onThisDay#save', 'url' => '/api/v1/onthisday', 'verb' => 'PUT'],
		['name' => 'onThisDay#exclude', 'url' => '/api/v1/onthisday/exclude', 'verb' => 'POST'],
		['name' => 'onThisDay#film', 'url' => '/api/v1/onthisday/film', 'verb' => 'POST'],

		// Share a film (owner side; the public side is /f/{token})
		['name' => 'filmShare#index', 'url' => '/api/v1/projects/{id}/shares', 'verb' => 'GET'],
		['name' => 'filmShare#create', 'url' => '/api/v1/projects/{id}/shares', 'verb' => 'POST'],
		['name' => 'filmShare#revoke', 'url' => '/api/v1/projects/{id}/shares/{linkId}', 'verb' => 'DELETE'],

		// Capsules
		['name' => 'capsule#index', 'url' => '/api/v1/capsules', 'verb' => 'GET'],
		['name' => 'capsule#create', 'url' => '/api/v1/capsules', 'verb' => 'POST'],
		['name' => 'capsule#show', 'url' => '/api/v1/capsules/{id}', 'verb' => 'GET'],
		['name' => 'capsule#update', 'url' => '/api/v1/capsules/{id}', 'verb' => 'PATCH'],
		['name' => 'capsule#destroy', 'url' => '/api/v1/capsules/{id}', 'verb' => 'DELETE'],
		['name' => 'capsule#addItem', 'url' => '/api/v1/capsules/{id}/items', 'verb' => 'POST'],
		['name' => 'capsule#upload', 'url' => '/api/v1/capsules/{id}/upload', 'verb' => 'POST'],
		['name' => 'capsule#addLetter', 'url' => '/api/v1/capsules/{id}/letter', 'verb' => 'POST'],
		['name' => 'capsule#deleteItem', 'url' => '/api/v1/capsules/{id}/items/{itemId}', 'verb' => 'DELETE'],
		['name' => 'capsule#seal', 'url' => '/api/v1/capsules/{id}/seal', 'verb' => 'POST'],
		['name' => 'capsule#breakSeal', 'url' => '/api/v1/capsules/{id}/break', 'verb' => 'POST'],
		['name' => 'capsule#open', 'url' => '/api/v1/capsules/{id}/open', 'verb' => 'GET'],
		['name' => 'capsule#echoes', 'url' => '/api/v1/capsules/{id}/echoes', 'verb' => 'GET'],
		['name' => 'capsule#downloadItem', 'url' => '/api/v1/capsules/{id}/items/{itemId}/download', 'verb' => 'GET'],
		['name' => 'capsule#adopt', 'url' => '/api/v1/capsules/{id}/adopt', 'verb' => 'POST'],
		['name' => 'capsule#createLink', 'url' => '/api/v1/capsules/{id}/link', 'verb' => 'POST'],
		['name' => 'capsule#revokeLink', 'url' => '/api/v1/capsules/{id}/link/{recipientId}', 'verb' => 'DELETE'],

		// Collect memories (owner side)
		['name' => 'contribution#status', 'url' => '/api/v1/capsules/{id}/contribute', 'verb' => 'GET'],
		['name' => 'contribution#enable', 'url' => '/api/v1/capsules/{id}/contribute', 'verb' => 'POST'],
		['name' => 'contribution#disable', 'url' => '/api/v1/capsules/{id}/contribute', 'verb' => 'DELETE'],
		['name' => 'contribution#approve', 'url' => '/api/v1/capsules/{id}/contributions/{contribId}/approve', 'verb' => 'POST'],
		['name' => 'contribution#reject', 'url' => '/api/v1/capsules/{id}/contributions/{contribId}/reject', 'verb' => 'POST'],

		// Public capsule access (token based, no session required)
		['name' => 'publicCapsule#info', 'url' => '/api/v1/public/{token}', 'verb' => 'GET'],
		['name' => 'publicCapsule#unlock', 'url' => '/api/v1/public/{token}/unlock', 'verb' => 'POST'],
		['name' => 'publicCapsule#download', 'url' => '/api/v1/public/{token}/items/{itemId}', 'verb' => 'GET'],
	],
];
