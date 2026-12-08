<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeminiController extends Controller
{
    public function tanyaGemini(Request $request): JsonResponse
    {
        $question = $request->query('question', 'Terangkan peraturan offside dalam sepak bola secara ringkas.');

        return $this->askGemini((string) $question);
    }

    public function chat(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'question' => ['required', 'string', 'max:1000'],
            'search_web' => ['sometimes', 'boolean'],
        ]);

        return $this->askGemini($validated['question'], $request->boolean('search_web'));
    }

    private function askGemini(string $question, bool $searchWeb = false): JsonResponse
    {
        $apiKey = config('services.gemini.key');

        if (! is_string($apiKey) || trim($apiKey) === '') {
            return response()->json([
                'message' => 'GEMINI_API_KEY belum dikonfigurasi.',
            ], 503);
        }

        $model = config('services.gemini.model', 'gemini-3.5-flash-lite');
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/'
            .rawurlencode((string) $model)
            .':generateContent';
        $caBundle = config('services.gemini.ca');
        $request = Http::connectTimeout(5)
            ->timeout(30)
            ->acceptJson()
            ->withHeaders([
                'x-goog-api-key' => $apiKey,
            ]);

        if (is_string($caBundle) && is_file($caBundle)) {
            $request->withOptions(['verify' => $caBundle]);
        }

        try {
            $payload = [
                'systemInstruction' => [
                    'parts' => [
                        [
                            'text' => 'Anda ialah KickHub AI, pembantu umum yang boleh membantu dengan pelbagai topik seperti pendidikan, teknologi, sains, budaya, tempat, sukan, dan soalan harian. Jawab dalam bahasa yang digunakan oleh pengguna dan sesuaikan tahap perincian dengan soalan. Jangan mereka-reka fakta atau mendakwa akses kepada maklumat peribadi. Jika anda tidak pasti tentang nama, singkatan, atau sesuatu fakta, nyatakan ketidakpastian dan minta konteks tambahan. Bagi jadual atau data khusus kejohanan KickHub, jangan mereka-reka maklumat yang tidak tersedia.'
                                .($searchWeb ? ' Gunakan carian web untuk menyemak nama, singkatan, tempat, atau maklumat terkini yang tidak jelas, kemudian sertakan sumber yang menyokong jawapan.' : ''),
                        ],
                    ],
                ],
                'contents' => [
                    [
                        'parts' => [
                            ['text' => trim($question)],
                        ],
                    ],
                ],
                'generationConfig' => [
                    'temperature' => 0.7,
                ],
            ];

            if ($searchWeb) {
                $payload['tools'] = [
                    ['google_search' => new \stdClass],
                ];
            }

            $response = $request->post($url, $payload)
                ->throw();

            $payload = $response->json();
            $candidate = data_get($payload, 'candidates.0', []);
            $answer = collect(data_get($candidate, 'content.parts', []))
                ->pluck('text')
                ->filter()
                ->implode("\n");

            if (! is_string($answer) || trim($answer) === '') {
                return response()->json([
                    'message' => 'Gemini tidak menghasilkan jawapan.',
                ], 502);
            }

            $sources = collect(data_get($candidate, 'groundingMetadata.groundingChunks', []))
                ->map(fn (array $chunk): array => $chunk['web'] ?? [])
                ->filter(function (array $source): bool {
                    $url = $source['uri'] ?? null;

                    return is_string($url)
                        && filter_var($url, FILTER_VALIDATE_URL)
                        && parse_url($url, PHP_URL_SCHEME) === 'https';
                })
                ->map(fn (array $source): array => [
                    'title' => $source['title'] ?? $source['uri'],
                    'url' => $source['uri'],
                ])
                ->unique('url')
                ->values();

            return response()->json([
                'answer' => $answer,
                'sources' => $sources,
            ]);
        } catch (RequestException $exception) {
            $status = $exception->response->status();

            Log::warning('Gemini API request failed.', [
                'status' => $status,
            ]);

            if ($status === 429) {
                return response()->json([
                    'message' => 'Google menolak permintaan kerana had penggunaan API atau tetapan billing. Had Gemini dan Google Search mungkin berasingan; sila semak kedua-duanya di Google AI Studio.',
                ], 429);
            }

            return response()->json([
                'message' => 'Gemini sedang tidak dapat dihubungi. Sila cuba sebentar lagi.',
            ], 502);
        } catch (\Throwable $exception) {
            Log::error('Unexpected Gemini integration error.', [
                'exception' => $exception,
            ]);

            return response()->json([
                'message' => 'Ralat berlaku semasa menyambung kepada Gemini.',
            ], 502);
        }
    }
}
