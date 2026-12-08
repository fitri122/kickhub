<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiChatPageTest extends TestCase
{
    public function test_ai_chat_is_public_and_shows_general_prompts(): void
    {
        $this->get(route('ai-chat'))
            ->assertOk()
            ->assertSee(__('KickHub AI'))
            ->assertSee(__('Google Gemini AI'))
            ->assertSee('Terbuka kepada semua · Tidak perlu log masuk')
            ->assertSee('Tanya tentang bola sepak, pelajaran, teknologi, perkara harian')
            ->assertSee('Boleh terangkan peraturan offside dengan ringkas?')
            ->assertSee('Apa berlaku apabila pemain dapat kad merah?')
            ->assertSee('Bagaimana kiraan mata peringkat kumpulan?')
            ->assertSee('Terangkan formasi 4-3-3 dengan mudah.')
            ->assertSee('Tanya apa sahaja...');
    }

    public function test_general_chat_question_is_sent_to_gemini(): void
    {
        config([
            'services.gemini.key' => 'test-gemini-key',
            'services.gemini.model' => 'gemini-3.5-flash-lite',
        ]);

        Http::preventStrayRequests();
        Http::fake([
            'generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => 'Saya perlukan sedikit konteks untuk mengenal pasti KVDSAZI.'],
                            ],
                        ],
                        'groundingMetadata' => [
                            'groundingChunks' => [
                                [
                                    'web' => [
                                        'title' => 'Source',
                                        'uri' => 'https://example.com/kvdsazi',
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ]),
        ]);

        $question = 'KVDSAZI berasal dari mana?';

        $this->postJson(route('ai-chat.send'), [
            'question' => $question,
            'search_web' => true,
        ])
            ->assertOk()
            ->assertJsonPath('answer', 'Saya perlukan sedikit konteks untuk mengenal pasti KVDSAZI.')
            ->assertJsonPath('sources.0.title', 'Source')
            ->assertJsonPath('sources.0.url', 'https://example.com/kvdsazi');

        Http::assertSent(fn ($request): bool => $request->data()['contents'][0]['parts'][0]['text'] === $question
            && str_contains(
                $request->data()['systemInstruction']['parts'][0]['text'],
                'pembantu umum'
            )
            && isset($request->data()['tools'][0]['google_search'])
        );
    }

    public function test_regular_chat_does_not_send_a_google_search_tool(): void
    {
        config([
            'services.gemini.key' => 'test-gemini-key',
            'services.gemini.model' => 'gemini-3.5-flash-lite',
        ]);

        Http::preventStrayRequests();
        Http::fake([
            'generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => 'Hai! Ada apa yang boleh saya bantu?'],
                            ],
                        ],
                    ],
                ],
            ]),
        ]);

        $this->postJson(route('ai-chat.send'), ['question' => 'hye'])
            ->assertOk()
            ->assertJsonPath('answer', 'Hai! Ada apa yang boleh saya bantu?');

        Http::assertSent(fn ($request): bool => $request->data()['contents'][0]['parts'][0]['text'] === 'hye'
            && ! isset($request->data()['tools'])
        );
    }

    public function test_chat_reports_when_gemini_quota_is_exhausted(): void
    {
        config([
            'services.gemini.key' => 'test-gemini-key',
            'services.gemini.model' => 'gemini-3.5-flash-lite',
        ]);

        Http::preventStrayRequests();
        Http::fake([
            'generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent' => Http::response([
                'error' => ['message' => 'Quota exceeded.'],
            ], 429),
        ]);

        $this->postJson(route('ai-chat.send'), ['question' => 'KVDSAZI dari mana?'])
            ->assertTooManyRequests()
            ->assertJsonPath(
                'message',
                'Google menolak permintaan kerana had penggunaan API atau tetapan billing. Had Gemini dan Google Search mungkin berasingan; sila semak kedua-duanya di Google AI Studio.'
            );
    }
}
