<?php

namespace App\Domain\Proposals\Dictation;

use Anthropic\Client;
use Anthropic\Messages\TextBlock;
use GuzzleHttp\Client as GuzzleClient;
use Psr\Http\Client\ClientInterface;
use RuntimeException;

/**
 * Interpretation of the dictated text with Claude (D-531): the catalog of the agent goes in
 * the system prompt, the answer is constrained by a JSON schema (structured outputs) whose enums are
 * the ids and codes of the catalog. The result is still checked by DictationResolver.
 */
final class ClaudeInterpreter implements DictationInterpreter
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $model,
        private readonly string $effort,
        private readonly int $timeout,
        private readonly ?ClientInterface $transporter = null,
    ) {}

    public function name(): string
    {
        return 'claude';
    }

    public function interpret(string $text, DictationCatalog $catalog, string $today): array
    {
        $client = new Client(apiKey: $this->apiKey, requestOptions: [
            'transporter' => $this->transporter ?? new GuzzleClient(['timeout' => $this->timeout]),
            'maxRetries' => 1,
        ]);

        $message = $client->messages->create(
            model: $this->model,
            maxTokens: 4000,
            system: $this->system($catalog, $today),
            messages: [['role' => 'user', 'content' => $text]],
            outputConfig: [
                'effort' => match ($this->effort) {
                    'medium' => 'medium',
                    'high' => 'high',
                    default => 'low',
                },
                'format' => ['type' => 'json_schema', 'schema' => $this->schema($catalog)],
            ],
        );

        if ($message->stopReason === 'refusal') {
            throw new RuntimeException('Claude declined the dictation.');
        }

        foreach ($message->content as $block) {
            if ($block instanceof TextBlock) {
                $data = json_decode($block->text, true);

                if (is_array($data)) {
                    /** @var array<string, mixed> $data */
                    return $data;
                }
            }
        }

        throw new RuntimeException('Claude gave no JSON answer.');
    }

    private function system(DictationCatalog $catalog, string $today): string
    {
        return <<<TXT
            Sei l'assistente del configuratore di proposte di sponsorizzazione sportiva di Infront Italy.
            Un agente commerciale detta a voce (la trascrizione può contenere errori) la proposta per un suo cliente.
            Traduci la frase nelle scelte del configuratore, usando SOLO gli id e i codici del catalogo qui sotto.

            Regole:
            - client_id: il cliente dell'agente nominato nella frase, anche in forma abbreviata; null se non è chiaro.
            - Periodo: date nel formato AAAA-MM-GG dentro la stagione. "da ottobre" = primo giorno del mese; "fino a marzo" = ultimo giorno del mese; "fine stagione" = fine della stagione. Null se non detto.
            - Un elemento per ogni club nominato e presente nel catalogo. Se la frase dà le stesse scelte a più club, ripetile per ciascuno.
            - Un club ha al massimo un pacchetto (tier) e un format LED. Usa solo i codici disponibili per quel club.
            - led_seconds: durata a partita in secondi, multiplo del passo dei LED ("un minuto" = 60, "un minuto e mezzo" = 90, "30 secondi" = 30), non oltre il residuo. Se è nominato un format senza durata usa 60 (o il residuo se è minore). Null senza format.
            - Hospitality: posti per variante, non oltre il residuo e non oltre il massimo per club. "Posti hospitality" senza variante = la prima variante disponibile.
            - Attenzione: "Premium" può essere sia un pacchetto sia una variante hospitality; è hospitality quando è legato a "posti" o "hospitality".
            - not_understood: le parti della frase che non riesci a tradurre (club non vendibili, opzioni inesistenti o esaurite, richieste oltre il residuo), in italiano, brevi.

            Oggi è il {$today}.

            {$catalog->describe()}
            TXT;
    }

    /**
     * @return array<string, mixed>
     */
    private function schema(DictationCatalog $catalog): array
    {
        $nullableEnum = fn (array $values, string $type): array => $values === []
            ? ['type' => 'null']
            : ['anyOf' => [['type' => $type, 'enum' => $values], ['type' => 'null']]];
        $nullableDate = ['anyOf' => [['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'], ['type' => 'null']]];
        $variants = $catalog->allCodes('variants');

        return [
            'type' => 'object',
            'properties' => [
                'client_id' => $nullableEnum(array_keys($catalog->clients), 'integer'),
                'starts_on' => $nullableDate,
                'ends_on' => $nullableDate,
                'clubs' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'club_id' => $catalog->clubs === [] ? ['type' => 'integer'] : ['type' => 'integer', 'enum' => array_keys($catalog->clubs)],
                            'tier' => $nullableEnum($catalog->allCodes('tiers'), 'string'),
                            'led_format' => $nullableEnum($catalog->allCodes('formats'), 'string'),
                            'led_seconds' => ['anyOf' => [['type' => 'integer'], ['type' => 'null']]],
                            'seats' => [
                                'type' => 'array',
                                'items' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'variant' => $variants === [] ? ['type' => 'string'] : ['type' => 'string', 'enum' => $variants],
                                        'seats' => ['type' => 'integer'],
                                    ],
                                    'required' => ['variant', 'seats'],
                                    'additionalProperties' => false,
                                ],
                            ],
                        ],
                        'required' => ['club_id', 'tier', 'led_format', 'led_seconds', 'seats'],
                        'additionalProperties' => false,
                    ],
                ],
                'not_understood' => ['type' => 'array', 'items' => ['type' => 'string']],
            ],
            'required' => ['client_id', 'starts_on', 'ends_on', 'clubs', 'not_understood'],
            'additionalProperties' => false,
        ];
    }
}
