# Compressor for Statamic

[![Packagist](https://img.shields.io/packagist/v/compressor-app/compressor-statamic.svg)](https://packagist.org/packages/compressor-app/compressor-statamic) [![CI](https://github.com/compressor-app/compressor-statamic/actions/workflows/ci.yml/badge.svg)](https://github.com/compressor-app/compressor-statamic/actions/workflows/ci.yml) [![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

> **Try Compressor free.** Every account starts with 200 MB of compression and full API access. No credit card needed. [Create a free account](https://app.compressor.app/signup?utm_source=github&utm_medium=readme&utm_campaign=compressor-statamic)

[![Watch the 32-second video: Compressor for Statamic](https://compressor.app/assets/images/videos/statamic-play.jpg)](https://compressor.app/videos/statamic)

The official [Statamic](https://statamic.com) addon for the [Compressor API](https://compressor.app/docs/api/getting-started).
Assets are compressed when they are uploaded, in a queued job, and replaced where they are stored. Images, video, audio and documents, on any disk your containers use: local, S3, R2 and the rest. The original of every file is kept, so any asset can be reverted.

[Laravel package](https://github.com/compressor-app/compressor-laravel) · [Overview and recipes](https://compressor.app/integrations/statamic) · [API reference](https://compressor.app/docs/api/getting-started) · [API keys](https://app.compressor.app) · [Help](https://compressor.app/help)

- **On upload.** Every uploaded or reuploaded asset is queued for compression. The upload itself never waits and never fails because of it.
- **In place.** The asset keeps its path, so every reference to it stays valid. Its meta data is updated and its Glide cache is cleared.
- **No binaries.** Nothing to install on the server: no `jpegoptim`, no `ffmpeg`. The work is done by the API.
- **More than images.** Video, audio and PDF documents are compressed as well as images.
- **Reversible.** The original of every file is kept until you delete it. Revert one asset or a whole container, and compress again from the original, so quality never degrades.
- **Glide images.** The resized images Glide generates for your pages can be compressed too.
- **In the control panel.** A settings page, an overview with savings by container and by file type, a printable report with CSV export, a dashboard widget, and "Compress" and "Revert to original" in the asset browser.
- **Existing assets.** One button, or one command, compresses what is already there.

## Requirements

- PHP 8.3 or later
- Statamic 6
- A queue worker is recommended. On the `sync` queue the upload waits for the compression.

## Installation

```sh
composer require compressor-app/compressor-statamic
```

Then give the addon your API key, which is on the API Keys page of the [dashboard](https://app.compressor.app). Either paste it in the control panel, under **Tools → Addons → Compressor**, and save: the key is checked against the API, and the page shows the name of the key and what is left of your quota. Or add it to `.env`:

```ini
COMPRESSOR_API_KEY=your-api-key
```

A key saved in the control panel is stored in `resources/addons/compressor-statamic.yaml` and takes the place of the one in `.env`. If that file is in a public repository, use `.env`.

Check the setup and see what is left of your quota:

```sh
php please compressor:status
```

That is all: new uploads are compressed from now on. Without an API key the addon does nothing.

## Control panel

### Settings

**Tools → Addons → Compressor** has the settings: the API key with its status and quota, whether uploads are compressed, which containers, whether originals are kept and Glide images compressed, the compression level for images, video, audio and documents, and the files to leave out. Super users see the page, and so do users with the permission to edit the settings of the addon.

### Overview

**Tools → Utilities → Compressor** shows:

- what compression saved in total and in percent, how many of your assets are compressed, and what is left of your quota,
- for every asset container how many assets are compressed, in the queue, not compressed yet or left out by the settings, and what was saved there,
- the savings by file type, and the latest compressions,
- the originals that are kept and the space they take, and the Glide images that were compressed.

One button compresses everything that is not compressed yet; each container has its own. Users need the **Compressor** utility permission.

### Asset list and asset editor

The asset list of every container gets a "Compression" column that says what each file saved, for example "66% smaller, 413.9 KB saved". The asset editor shows the sizes before and after, the date, and whether the original is kept. The column is added in memory: your blueprint files are not changed. To leave it out, set `COMPRESSOR_SAVINGS_FIELD=false`.

### Report

**Report** on the overview page opens the savings as a page of its own, made to be printed or saved as a PDF for a client: totals, containers, file types and the assets with the largest savings. **Export CSV** downloads one row for every compressed asset: container, path, type, size before and after, bytes and percent saved, date and the ID of the API job.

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
| `keep_originals` | `true` | Keep every file as it was before its first compression. See [Originals](#originals). |
| `originals.disk` | `local` | The disk the originals are kept on. `COMPRESSOR_ORIGINALS_DISK`. |
| `originals.path` | `compressor/originals` | The path on that disk. |
| `glide` | `false` | Compress the images Glide generates. See [Glide images](#glide-images). |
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

Press the **Compress assets** button on the overview page, which says how many are waiting, or select assets in the asset browser and choose **Compress**. The action is only offered on assets that are not compressed yet. An asset that is compressed gets **Compress again** instead, for example for after you changed the compression level, and **Revert to original**. A selection that holds both gets **Compress** with a switch to compress the others again. The actions are shown to users with the **Compress assets** permission who may edit the assets, and to super users.

### On the command line

```sh
php please compressor:assets                  # every container
php please compressor:assets main             # one container
php please compressor:assets --dry-run        # count, queue nothing
php please compressor:assets --force          # also the assets compressed before
```

An asset that was compressed is marked, and is not sent again until its file changes. The mark is the `compressor` key in the data of the asset: the ID of the job, the size before and after, the bytes saved and the date.

## Originals

Before an asset is compressed for the first time, its file is copied aside. With that original:

- **Revert to original**, in the asset browser and the asset editor, puts the file back. `php please compressor:revert` does it for a container, or for all of them (`--dry-run` counts first).
- Compressing again starts from the original, not from the result of the last compression, so quality does not degrade.

Originals are stored outside the asset containers, so Statamic does not list them: on the `local` disk under `compressor/originals`, which is `storage/app/private` in a new Laravel application. They follow an asset that is moved or renamed and go when it is deleted. An original is replaced when a new file is uploaded for the asset, and none is kept of a file that did not get smaller.

On a host without persistent local storage, keep them on another disk:

```ini
COMPRESSOR_ORIGINALS_DISK=s3
```

The overview page shows how many originals are kept and the space they take, and **Delete originals** removes them once you are sure. To stop keeping them, turn off **Keep originals** in the settings, or set `COMPRESSOR_KEEP_ORIGINALS=false`.

## Glide images

Most pages serve the resized images [Glide](https://statamic.dev/image-manipulation) generates, not the uploaded originals. Turn on **Compress Glide images** in the settings, or set `COMPRESSOR_GLIDE=true`, and every image Glide generates is compressed where Glide stores it, in a queued job. Until the job has run, and when it fails, the image is served as Glide made it.

Every generated image is one more file sent to the API, so it counts against your quota. A site with many sizes of many images needs a plan to match. Without a queue worker the image is compressed after the response was sent, so no visitor waits for it.

## Translations

The texts of the control panel can be changed or translated:

```sh
php artisan vendor:publish --tag=compressor-statamic-translations
```

## Events

| Event | When |
| --- | --- |
| `Compressor\Statamic\Events\AssetCompressed` | An asset went through compression. Has `asset` and `file`; `$event->file->written` tells whether the file was replaced, `$event->file->savedBytes()` by how much. |
| `Compressor\Statamic\Events\AssetReverted` | An asset was put back to its original. Has `asset`. |
| `Compressor\Statamic\Events\AssetCompressionFailed` | The compression failed for good. Has `container`, `path` and `exception`. The asset is as it was. |

A result that is not smaller is not written. A failure that can pass, such as a timeout or a rate limit, is tried three times; a file the API refuses is not tried again. Failures are written to the log.

With the [Git integration](https://statamic.dev/git-automation) of Statamic turned on, a compressed or reverted asset is committed like a reuploaded one.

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

To report a security problem, see [SECURITY.md](https://github.com/compressor-app/compressor-statamic/blob/main/SECURITY.md).

## License

MIT. See [LICENSE](LICENSE).
