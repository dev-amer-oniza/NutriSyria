<?php

namespace App\Services\Calculator\MealScan;

use App\Exceptions\MealScanUnavailable;
use App\Models\User;
use App\Services\Import\ArabicNormalizer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * "صوّر واكتب شو أكلت": a plate's photo and the eater's words → the calculator's lines, from our
 * approved ingredients only. The model proposes (Gemini, from our pantry); ScanMatcher checks
 * every line; the numbers come later from our database, as for any meal on the calculator. A
 * few a day per person and a cap for the site keep the free tier; the same words and photo
 * answer from the cache without asking again. Nothing here costs a free trial: the analysis
 * that follows does, as always.
 */
class MealScanner
{
    public function __construct(
        private readonly GeminiClient $gemini,
        private readonly ScanPantry $pantry,
    ) {}

    public function available(): bool
    {
        return $this->gemini->configured();
    }

    /**
     * @param  ?string  $photo  a data URL the browser made small (WebP/JPEG/PNG), or null
     * @return array{dish: string, size: string, lines: list<array<string, mixed>>, missing: list<string>, notes: list<string>}
     */
    public function scan(User $user, ?string $description, ?string $photo): array
    {
        $limits = (array) config('site.calculator.scan');
        $description = trim((string) $description);
        [$mime, $data] = $photo !== null ? self::image($photo) : [null, null];
        $pantry = $this->pantry->all();
        if ($pantry === []) {
            throw new MealScanUnavailable('ما في مكوّنات معتمدة بعد لنعبّي منها.');
        }

        $key = 'scan.v1.'.sha1($this->gemini->model().'|'.ArabicNormalizer::normalize($description).'|'.($data !== null ? sha1($data) : '').'|'.count($pantry));
        $answer = Cache::get($key);
        if (! is_array($answer)) {
            $this->spend($user, $limits);
            $answer = $this->gemini->json(self::INSTRUCTIONS, self::prompt($pantry, $description, $data !== null), $mime, $data, self::schema(array_keys($pantry), (int) $limits['max_lines']));
            Cache::put($key, $answer, now()->addDays((int) $limits['cache_days']));
        }

        $plate = ScanMatcher::match($answer, $pantry, $limits);
        DB::table('meal_scans')->insert([
            'user_id' => $user->id,
            'description' => $description !== '' ? mb_substr($description, 0, 500) : null,
            'has_photo' => $data !== null,
            'model' => mb_substr($this->gemini->model(), 0, 80),
            'dish' => $plate['dish'] !== '' ? $plate['dish'] : null,
            'lines' => json_encode($plate['lines']),
            'missing' => json_encode($plate['missing'], JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
        ]);

        return $plate;
    }

    /** The day's allowance: the person's, then the whole site's (both reset at Damascus midnight). */
    private function spend(User $user, array $limits): void
    {
        $day = Carbon::now((string) config('site.daily.timezone'))->toDateString();
        $mine = "scan.count.$day.".$user->id;
        $site = "scan.count.$day.site";
        if ((int) Cache::get($mine, 0) >= (int) $limits['per_day']) {
            throw new MealScanUnavailable('خلصت تعبئاتك لليوم ('.$limits['per_day'].'). فيك تعبّي المكوّنات بإيدك، أو ترجع بكرا.');
        }
        if ((int) Cache::get($site, 0) >= (int) $limits['site_per_day']) {
            throw new MealScanUnavailable('الخدمة وصلت حدّها لليوم. عبّي المكوّنات بإيدك هالمرة، أو جرّب بكرا.');
        }
        Cache::add($mine, 0, now()->addDays(2));
        Cache::add($site, 0, now()->addDays(2));
        Cache::increment($mine);
        Cache::increment($site);
    }

    /** @return array{0: string, 1: string} mime type and base64, from a data URL already checked by the request */
    private static function image(string $dataUrl): array
    {
        preg_match('#^data:(image/(?:webp|jpeg|png));base64,(.+)$#s', $dataUrl, $m);

        return [$m[1], $m[2]];
    }

    private const INSTRUCTIONS = <<<'TXT'
You estimate what is in ONE portion of food, as it was served and eaten, for a nutrition app in Syria.
You get the eater's own words (usually Syrian Arabic) and sometimes a photo of the plate.

Rules:
- Choose every ingredient ONLY from PANTRY, by its key (for example "r12"). Never invent a key.
- If something is not in PANTRY, set key to "none" and write its Arabic name in "name".
- For cooked parts, pick the cooked form when PANTRY has one (cooked rice, boiled lentils, cooked chicken).
  For fried food, add the oil it soaked up as its own line (an oil key), not the whole frying oil.
- "grams" is the weight of that ingredient in THIS portion as it sits on the plate
  (cooked weight for cooked forms, raw weight for raw forms).
- When the words give counts or sizes ("بيضتين", "3 أصابع كفتة", "صحن كبير", "نص رغيف"), follow them:
  the words are more reliable than the photo. For things counted in pieces (eggs, loaves, kofta fingers,
  falafel), also give "count".
- Without counts, assume a usual Syrian home or restaurant portion; use the photo to judge the size.
- "after" is true only for what goes on top after cooking (a drizzle of oil, pine nuts, a garnish).
- Leave out water, and salt or spices under 2 g. At most the allowed number of lines.
- "dish" is a short Arabic name of the meal. "size" is how big this portion looks: small, normal or large.
TXT;

    private static function prompt(array $pantry, string $description, bool $photo): string
    {
        return "PANTRY (key = food (form) / English):\n".ScanPantry::text($pantry)
            ."\n\nTHE EATER'S WORDS: ".($description !== '' ? $description : '(none: use the photo)')
            .($photo ? "\nA photo of the plate is attached." : "\nNo photo.");
    }

    /** The answer's shape; the key is held to our pantry ("none" for anything else). */
    private static function schema(array $keys, int $maxLines): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'dish' => ['type' => 'STRING'],
                'size' => ['type' => 'STRING', 'format' => 'enum', 'enum' => ['small', 'normal', 'large']],
                'lines' => [
                    'type' => 'ARRAY',
                    'maxItems' => (string) $maxLines,
                    'items' => [
                        'type' => 'OBJECT',
                        'properties' => [
                            'key' => ['type' => 'STRING', 'format' => 'enum', 'enum' => [...$keys, 'none']],
                            'name' => ['type' => 'STRING'],
                            'grams' => ['type' => 'NUMBER'],
                            'count' => ['type' => 'NUMBER', 'nullable' => true],
                            'after' => ['type' => 'BOOLEAN'],
                        ],
                        'required' => ['key', 'name', 'grams', 'after'],
                        'propertyOrdering' => ['key', 'name', 'grams', 'count', 'after'],
                    ],
                ],
            ],
            'required' => ['dish', 'size', 'lines'],
            'propertyOrdering' => ['dish', 'size', 'lines'],
        ];
    }
}
