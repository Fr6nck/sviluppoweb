<?php
declare(strict_types=1);

namespace App\Media;

use App\App;

/**
 * The photos of the site and where each one appears.
 *
 * The photos shipped with the site live in public/assets/img/photos; what the admin uploads goes
 * to the media folder. What changed (new photos, descriptions, places, gallery order) is saved with
 * the other edits, so every save is in the history and can be undone. Files are never deleted:
 * an older version may still point to them.
 */
final class Images
{
    public const KEY = 'media';
    public const MAX_PHOTOS = 80;
    public const MAX_GALLERY = 40;

    /** Places outside the gallery: label for the admin, and whether the owner (not only the agency) may change it. */
    public const SLOTS = [
        'unit.hero' => ['Pagina Appartamento · foto grande in apertura', true],
        'home.hero' => ['Home · apertura, prima foto (la casa)', false],
        'home.slide2' => ['Home · apertura, seconda foto che scorre', false],
        'home.slide3' => ['Home · apertura, terza foto che scorre', false],
        'home.slide4' => ['Home · apertura, quarta foto che scorre', false],
        'home.slide5' => ['Home · apertura, quinta foto che scorre', false],
        'home.slide6' => ['Home · apertura, sesta foto che scorre', false],
        'home.story' => ['Home · foto accanto alla presentazione dell’appartamento', false],
        'apartment.detail1' => ['Pagina Appartamento · prima foto accanto alla storia', false],
        'apartment.detail2' => ['Pagina Appartamento · seconda foto accanto alla storia', false],
        'area.photo' => ['Pagina Il quartiere · foto accanto al racconto', false],
        'book.summary' => ['Prenota · foto nel riepilogo', false],
        'menu.1' => ['Menu · prima foto piccola', false],
        'menu.2' => ['Menu · seconda foto piccola', false],
        'menu.3' => ['Menu · terza foto piccola', false],
        'social' => ['Anteprima del sito nei social e nelle chat', false],
    ];
    private const DEFAULTS = [
        'home.hero' => 'ingresso', 'home.slide2' => 'assisi-anfiteatro', 'home.slide3' => 'assisi-vicolo',
        'home.slide4' => 'assisi-basilica', 'home.slide5' => 'assisi-rocca', 'home.slide6' => 'assisi-valle', 'home.story' => 'camera', 'apartment.detail1' => 'specchio-roccia', 'apartment.detail2' => 'camera-como',
        'area.photo' => 'assisi-vicolo',
        'book.summary' => 'camera', 'menu.1' => 'bagno', 'menu.2' => 'finestra-cucina', 'menu.3' => 'credenza', 'social' => 'ingresso',
    ];

    /** @var array<string, array<string, mixed>>|null */
    private ?array $photos = null;

    public function __construct(private readonly App $app, private readonly Processor $processor = new Processor())
    {
    }

    public function dir(): string
    {
        return $this->app->mediaDir();
    }

    /** @return array<string, mixed> */
    private function state(): array
    {
        return ($this->app->overrides()->all()[self::KEY] ?? []) + ['photos' => [], 'slots' => [], 'galleries' => [], 'icon' => null];
    }

    private function save(array $state): void
    {
        $empty = !$state['photos'] && !$state['slots'] && !$state['galleries'] && $state['icon'] === null;
        $this->app->overrides()->replace(self::KEY, $empty ? null : $state);
        $this->photos = null;
        $this->app->forgetContent();
    }

    private function unit(): array
    {
        return $this->app->baseContent('rooms')[0];
    }

    /**
     * Every photo: id → sizes, where its files are, descriptions, credit, point of interest.
     * @return array<string, array<string, mixed>>
     */
    public function photos(): array
    {
        if ($this->photos !== null) {
            return $this->photos;
        }
        $alts = $this->app->baseContent('gallery');
        $saved = $this->state()['photos'];
        $all = [];
        foreach ($this->app->baseContent('photos') as $id => $meta) {
            $all[$id] = $meta + ['src' => '/assets/img/photos/' . $id, 'alt' => $alts[$id] ?? [], 'shipped' => true];
        }
        foreach ($saved as $id => $change) {
            $id = (string) $id;
            if (!isset($all[$id]) && !isset($change['file'])) {
                continue; // a description left behind for a photo that is no longer shipped
            }
            $base = $all[$id] ?? ['shipped' => false, 'alt' => []];
            if (isset($change['file'])) {
                $base = ['src' => '/assets/media/' . $change['file'], 'w' => (int) $change['w'], 'h' => (int) $change['h'], 'small' => (int) $change['small'], 'lqip' => (string) ($change['lqip'] ?? '')] + $base;
            }
            $all[$id] = ['alt' => ($change['alt'] ?? []) + $base['alt']] + array_intersect_key($change, ['credit' => 1, 'fx' => 1, 'fy' => 1]) + $base;
        }
        foreach ($all as $id => $photo) {
            $all[$id] = $photo + ['id' => (string) $id, 'credit' => '', 'fx' => 50, 'fy' => 50, 'lqip' => '', 'changed' => isset($saved[$id])];
        }
        return $this->photos = $all;
    }

    public function photo(string $id): ?array
    {
        return $this->photos()[$id] ?? null;
    }

    /** The photo shown in a place; falls back to the shipped choice if the saved one no longer exists. */
    public function slot(string $name): string
    {
        $saved = $this->state()['slots'][$name] ?? null;
        if (is_string($saved) && $this->photo($saved) !== null) {
            return $saved;
        }
        return $name === 'unit.hero' ? (string) $this->unit()['hero'] : (self::DEFAULTS[$name] ?? '');
    }

    /** @return list<string> */
    public function gallery(): array
    {
        $unit = $this->unit();
        $list = $this->state()['galleries'][$unit['id']] ?? $unit['gallery'];
        return array_values(array_filter(array_map('strval', $list), fn (string $id): bool => $this->photo($id) !== null));
    }

    /** Where a photo is used, in words: shown before deleting, and next to each photo. @return list<string> */
    public function usedIn(string $id): array
    {
        $places = [];
        foreach (self::SLOTS as $slot => [$label]) {
            if ($this->slot($slot) === $id) {
                $places[] = $label;
            }
        }
        if (in_array($id, $this->gallery(), true)) {
            $places[] = 'Galleria dell’appartamento';
        }
        return $places;
    }

    public function icon(): ?string
    {
        $stem = $this->state()['icon'];
        return is_string($stem) && is_file($this->dir() . "/$stem-512.png") ? $stem : null;
    }

    /** URL of one size of the site icon, or null while the original icon is in use. */
    public function iconUrl(string $size): ?string
    {
        $stem = $this->icon();
        return $stem === null ? null : $this->app->basePath . "/assets/media/$stem-$size.png";
    }

    // ---------- changes ----------

    /** @param array<string, string> $alt per language */
    public function add(?array $upload, array $alt, bool $toGallery): string
    {
        if (count($this->photos()) >= self::MAX_PHOTOS) {
            throw new MediaException('Ci sono già ' . self::MAX_PHOTOS . ' foto: elimina quelle che non usi prima di caricarne altre.');
        }
        $alt = $this->cleanAlt($alt);
        $id = 'f-' . bin2hex(random_bytes(4));
        $stem = $this->stem($id);
        $meta = $this->processor->photo($upload, $this->dir(), $stem);
        $state = $this->state();
        $state['photos'][$id] = $meta + ['file' => $stem, 'alt' => $alt];
        if ($toGallery && count($this->gallery()) < self::MAX_GALLERY) {
            $state['galleries'][$this->unit()['id']] = [...$this->gallery(), $id];
        }
        $this->save($state);
        return $id;
    }

    /** New pixels for an existing photo: it changes everywhere the photo appears. */
    public function replace(string $id, ?array $upload): void
    {
        $this->must($id);
        $stem = $this->stem($id);
        $meta = $this->processor->photo($upload, $this->dir(), $stem);
        $state = $this->state();
        // A new picture has its own point of interest: the old one would frame the wrong thing.
        $state['photos'][$id] = $meta + ['file' => $stem] + array_diff_key($state['photos'][$id] ?? [], ['fx' => 1, 'fy' => 1]);
        $this->save($state);
    }

    /** @param array<string, string> $alt */
    public function describe(string $id, array $alt, ?string $credit, int $fx, int $fy): void
    {
        $photo = $this->must($id);
        $alt = $this->cleanAlt($alt);
        $state = $this->state();
        $entry = array_intersect_key($state['photos'][$id] ?? [], ['file' => 1, 'w' => 1, 'h' => 1, 'small' => 1, 'lqip' => 1]);
        $original = $photo['shipped'] ? ($this->app->baseContent('gallery')[$id] ?? []) : [];
        // Only what differs from the shipped photo is kept: writing the original text back removes the change.
        if (isset($entry['file']) || $alt != $original) {
            $entry['alt'] = $alt;
        }
        $credit = $credit === null ? (string) $photo['credit'] : mb_substr(trim($credit), 0, 120);
        if ($credit !== '') {
            $entry['credit'] = $credit;
        }
        [$fx, $fy] = [self::step($fx), self::step($fy)];
        if ($fx !== 50 || $fy !== 50) {
            $entry += ['fx' => $fx, 'fy' => $fy];
        }
        if ($entry) {
            $state['photos'][$id] = $entry;
        } else {
            unset($state['photos'][$id]);
        }
        $this->save($state);
    }

    /** A shipped photo goes back to its original picture, description and framing. */
    public function restore(string $id): void
    {
        if (!$this->must($id)['shipped']) {
            throw new MediaException('Questa foto è stata caricata da qui: non ha un originale a cui tornare.');
        }
        $state = $this->state();
        unset($state['photos'][$id]);
        $this->save($state);
    }

    public function delete(string $id): void
    {
        if ($this->must($id)['shipped']) {
            throw new MediaException('Le foto originali del sito non si eliminano: puoi toglierle dalla galleria o sostituirle.');
        }
        $places = array_diff($this->usedIn($id), ['Galleria dell’appartamento']);
        if ($places) {
            throw new MediaException('Questa foto è in uso (' . implode('; ', $places) . '). Scegli prima un’altra foto per quei punti.');
        }
        $state = $this->state();
        unset($state['photos'][$id]);
        $unit = $this->unit()['id'];
        if (in_array($id, $this->gallery(), true)) {
            $state['galleries'][$unit] = array_values(array_diff($this->gallery(), [$id]));
        }
        $this->save($state);
    }

    /** @param array<string, mixed> $choices slot → photo id; $ownerOnly limits the change to the places the owner may touch */
    public function place(array $choices, bool $ownerOnly): void
    {
        $state = $this->state();
        foreach (self::SLOTS as $slot => [, $owner]) {
            $id = $choices[$slot] ?? null;
            if (!is_string($id) || ($ownerOnly && !$owner)) {
                continue;
            }
            $this->must($id);
            $default = $slot === 'unit.hero' ? $this->unit()['hero'] : self::DEFAULTS[$slot];
            if ($id === $default) {
                unset($state['slots'][$slot]);
            } else {
                $state['slots'][$slot] = $id;
            }
        }
        $this->save($state);
    }

    /** @param 'add'|'remove'|'up'|'down'|'reset' $action */
    public function arrange(string $action, string $id = ''): void
    {
        $list = $this->gallery();
        $at = array_search($id, $list, true);
        if ($action === 'add') {
            $this->must($id);
            if ($at !== false) {
                return;
            }
            if (count($list) >= self::MAX_GALLERY) {
                throw new MediaException('La galleria ha già ' . self::MAX_GALLERY . ' foto: togline una prima di aggiungerne un’altra.');
            }
            $list[] = $id;
        } elseif ($action === 'reset') {
            $list = $this->unit()['gallery'];
        } elseif ($at === false) {
            return;
        } elseif ($action === 'remove') {
            if (count($list) === 1) {
                throw new MediaException('La galleria non può restare vuota: aggiungi un’altra foto prima di togliere questa.');
            }
            array_splice($list, $at, 1);
        } else {
            $to = $action === 'up' ? $at - 1 : $at + 1;
            if ($to < 0 || $to >= count($list)) {
                return;
            }
            [$list[$at], $list[$to]] = [$list[$to], $list[$at]];
        }
        $state = $this->state();
        $unit = $this->unit();
        if ($list === array_values($unit['gallery'])) {
            unset($state['galleries'][$unit['id']]);
        } else {
            $state['galleries'][$unit['id']] = $list;
        }
        $this->save($state);
    }

    public function setIcon(?array $upload): void
    {
        $stem = 'icona-' . bin2hex(random_bytes(3));
        $this->processor->icon($upload, $this->dir(), $stem);
        $this->save(['icon' => $stem] + $this->state());
    }

    public function restoreIcon(): void
    {
        $this->save(['icon' => null] + $this->state());
    }

    // ---------- helpers ----------

    private function must(string $id): array
    {
        return $this->photo($id) ?? throw new MediaException('Questa foto non esiste più: forse è stata eliminata in un’altra scheda.');
    }

    /** A new file name at every upload: browsers keep pictures for a year, so the same name would show the old one. */
    private function stem(string $id): string
    {
        return $id . '-' . bin2hex(random_bytes(3));
    }

    /** @return array<string, string> */
    private function cleanAlt(array $alt): array
    {
        $clean = [];
        foreach ($this->app->locales() as $locale) {
            $text = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($alt[$locale] ?? '')) ?? ''), 0, 200);
            if ($text === '') {
                throw new MediaException('Scrivi la descrizione della foto in ogni lingua: è ciò che sente chi non vede e ciò che legge Google.');
            }
            $clean[$locale] = $text;
        }
        return $clean;
    }

    /** The point of interest moves in steps of ten: one style rule per step, no inline styles (the site forbids them). */
    public static function step(int $value): int
    {
        return max(0, min(100, (int) (round($value / 10) * 10)));
    }
}
