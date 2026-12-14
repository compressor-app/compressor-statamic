# Compressor for Statamic

[![Packagist](https://img.shields.io/packagist/v/compressor-app/compressor-statamic.svg)](https://packagist.org/packages/compressor-app/compressor-statamic) [![CI](https://github.com/compressor-app/compressor-statamic/actions/workflows/ci.yml/badge.svg)](https://github.com/compressor-app/compressor-statamic/actions/workflows/ci.yml) [![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

> **Try Compressor free.** Every account starts with 200 MB of compression and full API access. No credit card needed. [Create a free account](https://app.compressor.app/signup?utm_source=github&utm_medium=readme&utm_campaign=compressor-statamic)

The official [Statamic](https://statamic.com) addon for the [Compressor API](https://compressor.app/docs/api/getting-started).
Assets are compressed when they are uploaded, in a queued job, and replaced where they are stored. Images, video, audio and documents, on any disk your containers use: local, S3, R2 and the rest.

[Laravel package](https://github.com/compressor-app/compressor-laravel) · [Overview and recipes](https://compressor.app/integrations/laravel) · [API reference](https://compressor.app/docs/api/getting-started) · [API keys](https://app.compressor.app) · [Help](https://compressor.app/help)

- **On upload.** Every uploaded or reuploaded asset is queued for compression. The upload itself never waits and never fails because of it.
- **In place.** The asset keeps its path, so every reference to it stays valid. Its meta data is updated and its Glide cache is cleared.
- **No binaries.** Nothing to install on the server: no `jpegoptim`, no `ffmpeg`. The work is done by the API.
- **In the control panel.** A settings page, an overview with your savings and quota, a dashboard widget, and a "Compress" action in the asset browser.
- **Existing assets.** One button, or one command, compresses what is already there.

## Requirements

- PHP 8.3 or later
- Statamic 6
- A queue worker is recommended. On the `sync` queue the upload waits for the compression.

## Installation

```sh
composer require compressor-app/compressor-statamic
```

Add your API key to `.env`. The key is on the API Keys page of the [dashboard](https://app.compressor.app):

```ini
COMPRESSOR_API_KEY=your-api-key
```

Check the setup and see what is left of your quota:

```sh
php please compressor:status
```

That is all: new uploads are compressed from now on. Without an API key the addon does nothing.

## Control panel

### Settings

**Tools → Addons → Compressor** has the settings: whether uploads are compressed, which containers, the compression level for images, video, audio and documents, and the files to leave out. Super users see the page, and so do users with the permission to edit the settings of the addon.

### Overview

**Tools → Utilities → Compressor** shows what compression has saved, what is left of your quota, and for every asset container how many assets are compressed, in the queue, not compressed yet, or left out by the settings. One button compresses everything that is not compressed yet; each container has its own. Users need the **Compressor** utility permission.

### Dashboard widget

Add the widget to `widgets` in `config/statamic/cp.php` to see the savings and the quota on the dashboard:

```php
'widgets' => [
    ['type' => 'compressor', 'width' => 50],
],
```

## Configuration file

The settings page is all most sites need. The same settings can live in a file, which is useful for defaults that are deployed with the code. Publish it to `config/statamic/compressor.php`:

```sh
php artisan vendor:publish --tag=compressor-statamic-config
```

Until the settings page is saved for the first time, the file decides. After that the page does, and the file only supplies the API options beyond the compression level.

| Setting | Default | What it does |
| --- | --- | --- |
| `on_upload` | `true` | Compress assets when they are uploaded or reuploaded. `COMPRESSOR_ON_UPLOAD=false` turns it off; the action and the command still work. |
| `containers.only` | `[]` | Handles of the only containers to compress. Empty: all. |
| `containers.except` | `[]` | Handles of containers to leave out. |
| `skip.extensions` | `[]` | Extensions that are never sent, without the dot: `['gif', 'svg']`. |
| `skip.mime_types` | `[]` | MIME types that are never sent, complete (`image/gif`) or a whole group (`video/*`). |
| `min_size` | `10000` | Files smaller than this many bytes are left alone. |
| `max_size` | `null` | Files larger than this many bytes are left alone. Set it to the largest file of your plan. |
| `options` | `[]` | The settings of the API, by kind of file. See below. |

The queue connection and the queue name are those of the Laravel package: `COMPRESSOR_QUEUE_CONNECTION` and `COMPRESSOR_QUEUE`.

### API options

`options` takes the settings of the API as they are written in the [API documentation](https://compressor.app/docs/api/getting-started), grouped by the kind of file:

```php
'options' => [
    'image' => ['compression' => 'ultra', 'resize' => ['mode' => 'auto', 'width' => 2560]],
    'video' => ['compression' => 'medium'],
],
```

The compression levels are `medium` (the best quality), `high` (the default) and `ultra` (the smallest file). A level chosen on the settings page replaces the one in the file.

An asset is compressed in place, so it cannot be converted to another format: a new format would change the path of the asset and break every reference to it. Options with `output.format` are refused. To serve WebP or AVIF, keep using Glide; it works from the compressed original.

## Existing assets

### In the control panel

Press **Compress all assets** on the overview page, or select assets in the asset browser and choose **Compress**. The action is shown to users with the **Compress assets** permission who may edit the assets, and to super users.

### On the command line

```sh
php please compressor:assets                  # every container
php please compressor:assets main             # one container
php please compressor:assets --dry-run        # count, queue nothing
php please compressor:assets --force          # also the assets compressed before
```

An asset that was compressed is marked, and is not sent again until its file changes. The mark is the `compressor` key in the data of the asset: the ID of the job, the bytes saved and the size afterwards.

## Translations

The texts of the control panel can be changed or translated:

```sh
php artisan vendor:publish --tag=compressor-statamic-translations
```

## Events

| Event | When |
| --- | --- |
| `Compressor\Statamic\Events\AssetCompressed` | An asset went through compression. Has `asset` and `file`; `$event->file->written` tells whether the file was replaced, `$event->file->savedBytes()` by how much. |
| `Compressor\Statamic\Events\AssetCompressionFailed` | The compression failed for good. Has `container`, `path` and `exception`. The asset is as it was. |

A result that is not smaller is not written. A failure that can pass, such as a timeout or a rate limit, is tried three times; a file the API refuses is not tried again. Failures are written to the log.

With the [Git integration](https://statamic.dev/git-automation) of Statamic turned on, a compressed asset is committed like a reuploaded one.

## Testing

`Compressor::fake()` of the Laravel package stands in for the API, so nothing leaves the application:

```php
use Compressor\Laravel\Facades\Compressor;

Compressor::fake();

// Upload an asset

Compressor::assertCompressed('photos/me.jpg', 'assets');
```

## Support

Questions and problems: [compressor.app/help](https://compressor.app/help), or an [issue](https://github.com/compressor-app/compressor-statamic/issues) in this repository.

## License

MIT. See [LICENSE](LICENSE).
