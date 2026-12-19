<?php

namespace App\Services\Calculator\MealScan;

use App\Exceptions\MealScanUnavailable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Gemini's generateContent, asked for JSON in a fixed shape (responseSchema): the words, an
 * optional photo, and the instructions. Field names as Google's discovery document gives them
 * (v1beta: contents/parts/inlineData, generationConfig.responseMimeType/responseSchema). The
 * key goes in the x-goog-api-key header, so it never appears in a logged address.
 */
class GeminiClient
{
    public function configured(): bool
    {
        return filled(config('services.gemini.key'));
    }

    public function model(): string
    {
        return (string) config('services.gemini.model');
    }

    /**
     * @param  array<string, mixed>  $schema  OpenAPI-subset schema of the answer
     * @return array<string, mixed> the answer, decoded
     */
    public function json(string $instructions, string $prompt, ?string $imageMime, ?string $imageBase64, array $schema): array
    {
        if (! $this->configured()) {
            throw new MealScanUnavailable('هالخدمة لسا مو مفعّلة. عبّي المكوّنات بإيدك هالمرة.');
        }

        $parts = [];
        if ($imageBase64 !== null && $imageMime !== null) {
            $parts[] = ['inlineData' => ['mimeType' => $imageMime, 'data' => $imageBase64]];
        }
        $parts[] = ['text' => $prompt];

        $url = rtrim((string) config('services.gemini.url'), '/').'/models/'.$this->model().':generateContent';

        try {
            $response = Http::withHeaders(['x-goog-api-key' => (string) config('services.gemini.key')])
                ->acceptJson()
                ->timeout((int) config('services.gemini.timeout', 40))
                ->post($url, [
                    'systemInstruction' => ['parts' => [['text' => $instructions]]],
                    'contents' => [['role' => 'user', 'parts' => $parts]],
                    'generationConfig' => [
                        'responseMimeType' => 'application/json',
                        'responseSchema' => $schema,
                        'temperature' => 0.2,
                    ],
                ]);
        } catch (ConnectionException) {
            throw new MealScanUnavailable('ما قدرنا نوصل لخدمة التحليل هلّق. جرّب بعد شوي.');
        }

        if (! $response->successful()) {
            Log::warning('Gemini answered '.$response->status(), ['body' => mb_substr($response->body(), 0, 500)]);
            throw new MealScanUnavailable(match ($response->status()) {
                429 => 'الخدمة مشغولة كتير هلّق. جرّب بعد شوي.',
                400 => 'ما قدرنا نقرأ الصورة أو الوصف. جرّب صورة تانية أو اكتب أوضح.',
                default => 'خدمة التحليل ما عم تجاوب هلّق. جرّب بعد شوي.',
            });
        }

        $candidate = $response->json('candidates.0');
        $text = '';
        foreach ($candidate['content']['parts'] ?? [] as $part) {
            if (! ($part['thought'] ?? false) && isset($part['text'])) {
                $text .= $part['text'];
            }
        }
        $answer = json_decode($text, true);
        if (($candidate['finishReason'] ?? 'STOP') !== 'STOP' || ! is_array($answer)) {
            Log::warning('Gemini gave no usable answer', ['finish' => $candidate['finishReason'] ?? null]);
            throw new MealScanUnavailable('ما طلع معنا جواب واضح لهالصحن. جرّب تكتب أوضح شو فيه.');
        }

        return $answer;
    }
}
