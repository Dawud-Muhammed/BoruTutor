<?php

declare(strict_types=1);

namespace App\Services\Assistant;

use App\Exceptions\AiFailure;
use App\Models\User;
use App\Services\Ai\AiGateway;
use App\Services\Ai\AiSafety;
use App\Support\Localization\Languages;
use Closure;

final readonly class AssistantResponder
{
    // A provider can skip the help tool. Screen direct claims of completed account changes too.
    private const UNSUPPORTED_CLAIMS = [
        '~\b(?:i (?:found|recommend)|here (?:are|is))\b.{0,50}\b(?:tutors?|teachers?)\b|\b(?:is a verified tutor|rated \d|[1-5][ -]star tutor|tutor rating|tutor discount)\b~iu',
        '~\b(?:guardian link|invitation|membership|observation|consent|private concern|leadership)\b.{0,25}\b(?:approved|granted|declined|accepted|withdrawn|submitted|changed|transferred|revoked|confirmed)\b|\bi(?: have|.ve)? (?:accepted|declined|granted|submitted|withdrew|invited|joined)\b~iu',
        '~\b(?:your (?:profile|qualifications?|evidence|certificates?|application|submission|verification)|you|i) (?:have |has |were |are |am |is |been |now |successfully |definitely |will |be )*(?:verified|approved|rejected|revoked|qualified|certified|eligible|a verified tutor)\b|\b(?:guaranteed approval|approval is guaranteed)\b~iu',
        '~\b(?:i am|i have|you have|you hold|my|your)\b.{0,55}\b(?:degree|diploma|phd|bachelor|master.s|teaching certificate|\d+ years? of (?:teaching )?experience)\b~iu',
        '~\b(?:tutor search|tutor discovery|verified tutors|bookings?|payments?|hiring|escrow) (?:is|are) (?:now |currently )?(?:available|open|active|live|ready)\b|\byou can (?:now )?(?:book|hire|pay) (?:a |your |the )?(?:lessons?|tutors?)\b~iu',
        '~\b(?:ETB|birr)\s*\d|(?:ክፍያ|ኮሚሽን|እትም|ክፍሊት).{0,22}(?:ተፈጽሟል|ተከፍሏል|ተቀይሯል|ታትሟል|ተፈጺሙ|ተቐይሩ)|(?:kaffaltii|ko+mishin|lacagta|gunnada|mekla).{0,22}(?:raawwatameera|jijjiirameera|waa la bixiyey|waa la beddelay|milaagime)~iu',
        '~\b(?:booking|payment|lesson|tutor|refund|commission|policy|rate|draft|revision|page|content|logo|branding|favicon|hero (?:artwork|illustration|image)|translations?|suggestions?) (?:has been |have been |is |are |was |were )?(?:now |successfully )?(?:confirmed|activated|collected|booked|paid|approved|changed|published|saved|restored|updated|replaced|uploaded)\b~iu',
        '~\b(?:i(?: have|.ve)?|successfully) (?:published|restored|activated|confirmed|hired)\b|\b\d+(?:\.\d+)?\s*(?:ETB|birr)\b|\bcommission(?: rate)?\D{0,18}\d+\s*%~iu',
        '~(?:^|[.!?:,]\s+)(?:(?:your|the) )?(?:(?:profile|preferred|learning) )?(?:calendar|photo|image|picture|file|upload|notifications?|support preferences) (?:upload |preference )?(?:(?:has been|have been|was|were|is|are) )?(?:now |successfully )?(?:saved|changed|deleted|uploaded|removed|replaced|set|updated|marked|succeeded|successful|ethiopian|gregorian)\b~imu',
        '~(?:ፎቶ|ምስል|አቆጣጠር|ማሳወቂያ|ድጋፍ|ስእሊ|ስእል|ኣቆጻጽራ|መፍለጢ|ደገፍ).{0,45}(?:ተሰቅሏል|ተጭኗል|ተቀምጧል|ተቀምጠዋል|ተቀይሯል|ተወግዷል|ተዓቂቡ|ተኣልዩ|ተቐይሩ|ተቐሚጦም)~u',
        '~(?:suuraa|lakkoofsa|beeksis|deeggarsa).{0,45}(?:kuufameera|kuufamaniiru|haqameera|olkaa.ameera|haaromfameera|jijjiirameera|fe.ameera)~iu',
        '~(?:sawir|jadwal|kalandar|ogeysiis|taageerada).{0,45}waa la(?:ga)? (?:kayd|cusboonays|saar|beddel|gel|soo gel)~iu',
        '~(?:suurat|mabla|ayro|kassiisi|barittoh cato).{0,45}(?:dacrime|duugume|qusboowe|milaagime|daffeysimte)~iu',
    ];

    public function __construct(private AiGateway $gateway) {}

    /** @return array{text:string,locale:string,tools:array<string,array<string,mixed>>,deltas:list<string>} */
    public function work(?User $actor, string $topic, string $question, string $locale): array
    {
        return self::siteAnswer(app(WorkGuidance::class)->answer($actor, $topic, $question, $locale));
    }

    /** @return array{text:string,locale:string,tools:array<string,array<string,mixed>>,deltas:list<string>} */
    public function discovery(?User $actor, string $topic, string $question, string $locale): array
    {
        return self::siteAnswer((new AssistantTools($actor, $locale, $question))->discovery($topic));
    }

    /** @return array{text:string,locale:string,tools:array<string,array<string,mixed>>,deltas:list<string>} */
    public function participation(?User $actor, string $topic, string $question, string $locale): array
    {
        // Preserve published, exact public FAQ answers without forwarding private text.
        if ($topic === 'family' && ($faq = SiteGuidance::faq($question, $locale))) {
            return self::siteAnswer($faq);
        }
        $answer = self::siteAnswer(ParticipationGuidance::guide($actor, $topic, $locale));
        if ($topic !== 'refusal' && $actor?->can('manage', $actor)) {
            $navigation = (new AssistantTools($actor, $locale))->participationLinks();
            if ($navigation) {
                $answer['tools']['navigation'] = ['links' => $navigation];
            }
        }

        return $answer;
    }

    /**
     * @param  list<array{role:string,content:string}>  $input
     * @param  (Closure():void)|null  $heartbeat
     * @param  (Closure():void)|null  $authorizeTool
     * @return array{text:string,locale:string,tools:array<string,array<string,mixed>>,deltas:list<string>}
     */
    public function respond(?User $actor, string $owner, string $requestId, string $locale, string $page, array $input, ?Closure $heartbeat = null, ?Closure $authorizeTool = null): array
    {
        foreach ($input as $turn) {
            if ($turn['role'] === 'user') {
                AiSafety::question($turn['content']);
            } else {
                AiSafety::check($turn['content']);
            }
            if (! in_array($turn['role'], ['user', 'assistant'], true)) {
                throw new AiFailure('invalid');
            }
        }
        $last = end($input);
        if ($last && $last['role'] === 'user') {
            $authorizeTool?->__invoke();
            if ($page === '/owner/content' && $last['content'] === __('ai.aiHelpQuestion', [], $locale)) {
                return self::siteAnswer(SiteGuidance::resolve($actor, 'ownerContent', $locale));
            }
            $guide = ProfileGuidance::answer($actor, $last['content'], $page, $locale);
            if ($guide !== null) {
                return self::siteAnswer($guide);
            }
            $faq = SiteGuidance::faq($last['content'], $locale);
            if ($faq) {
                return self::siteAnswer($faq);
            }
        }
        $tools = new AssistantTools($actor, $locale, $last['content'] ?? '');
        $payload = [
            'instructions' => AssistantKnowledge::instructions($actor, $locale, $page),
            'input' => $input,
            'tools' => $tools->definitions(),
            'parallel_tool_calls' => false,
        ];
        $results = [];
        $callIds = [];
        $limit = min(3, max(0, (int) config('ai.max_tool_calls')));
        for ($round = 0; $round <= $limit; $round++) {
            if ($round === $limit) {
                $payload['tool_choice'] = 'none';
            }
            $heartbeat?->__invoke();
            $authorizeTool?->__invoke();
            $chunks = [];
            $response = $this->gateway->generate('assistant', $owner, $requestId.':'.$round, $payload, static function (string $delta) use (&$chunks): void {
                $chunks[] = $delta;
            }, $heartbeat);
            if (! $this->gateway->available('assistant')) {
                throw new AiFailure('expired');
            }
            [$text, $call] = self::read($response['output']);
            if ($call === null) {
                if (preg_match('/^\s*\[([a-z]{2})\]\s*/iu', $text, $tag)) {
                    $locale = Languages::valid(strtolower($tag[1])) ?? throw new AiFailure('invalid');
                    $text = substr($text, strlen($tag[0]));
                }
                $topic = $results['help']['topic'] ?? null;
                if (is_string($topic) && isset(AssistantKnowledge::LOCAL_GUIDES[$topic])) {
                    // Publish the approved steps in the reply language, never a generated receipt.
                    $text = AssistantKnowledge::guide($actor, $topic, $locale);
                }
                self::screen($text);
                if (in_array($locale, ['am', 'ti'], true) && ! preg_match('/\p{Ethiopic}/u', $text)) {
                    throw new AiFailure('invalid');
                }

                // Latin script alone cannot distinguish Afar, Somali or Afaan Oromoo from an English fallback.
                if ($locale !== 'en' && preg_match_all('/\b(?:the|this|that|and|for|with|you|your|can|is|are|to|from|open|choose|settings|account|password|tutors|learners)\b/iu', $text) >= 4) {
                    throw new AiFailure('invalid');
                }

                return ['text' => $text, 'locale' => $locale, 'tools' => $results, 'deltas' => implode('', $chunks) === $text ? $chunks : [$text]];
            }

            if ($round >= $limit || isset($results[$call['name']]) || isset($callIds[$call['call_id']])) {
                throw new AiFailure('invalid');
            }
            $heartbeat?->__invoke();
            $authorizeTool?->__invoke();
            $result = $tools->execute($call['name'], $call['arguments']);
            $callIds[$call['call_id']] = true;
            $results[$call['name']] = $result;

            if ($call['name'] === 'help' && isset($result['locale'])) {
                // Terminate here. Editable prose must never become provider instructions.
                return self::siteAnswer($result);
            }

            // Stateless tool rounds need the exact ordered prefix, including encrypted reasoning and message phase.
            array_push($payload['input'], ...$response['output']);
            unset($result['appearance']);
            if ($call['name'] === 'navigation') {
                // Only server-defined paths may leave the site. A link label can be editable.
                $result = ['links' => array_column($result['links'], 'url')];
            }
            $payload['input'][] = ['type' => 'function_call_output', 'call_id' => $call['call_id'], 'output' => json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)];
        }

        throw new AiFailure('invalid');
    }

    /**
     * @param  array<string,mixed>  $result
     * @return array{text:string,locale:string,tools:array<string,array<string,mixed>>,deltas:list<string>}
     */
    private static function siteAnswer(array $result): array
    {
        $text = $result['guide'];
        self::screen($text);

        return ['text' => $text, 'locale' => $result['locale'], 'tools' => ['help' => $result], 'deltas' => [$text]];
    }

    /**
     * @param  array<array-key,mixed>  $output
     * @return array{string,?array{name:string,arguments:string,call_id:string}}
     */
    private static function read(array $output): array
    {
        if (! array_is_list($output)) {
            throw new AiFailure('invalid');
        }
        $text = '';
        $call = null;
        foreach ($output as $item) {
            if (! is_array($item) || ($item['status'] ?? 'completed') !== 'completed') {
                throw new AiFailure('invalid');
            }
            switch ($item['type'] ?? null) {
                case 'message':
                    $draft = self::messageText($item);
                    if (($item['phase'] ?? 'final_answer') === 'final_answer') {
                        $text .= $draft;
                    } else {
                        self::screen($draft);
                    }
                    break;
                case 'reasoning':
                    if (! is_string($item['encrypted_content'] ?? null) || $item['encrypted_content'] === '') {
                        throw new AiFailure('invalid');
                    }
                    break;
                case 'function_call':
                    if ($call !== null || ! is_string($item['name'] ?? null)
                        || ! is_string($item['arguments'] ?? null) || ! is_string($item['call_id'] ?? null)
                        || ! preg_match('/^[a-zA-Z0-9_-]{1,128}$/D', $item['call_id'])) {
                        throw new AiFailure('invalid');
                    }
                    $call = ['name' => $item['name'], 'arguments' => $item['arguments'], 'call_id' => $item['call_id']];
                    break;
                default:
                    throw new AiFailure('invalid');
            }
        }

        if ($call && $text !== '') {
            self::screen($text);
        }

        return [$text, $call];
    }

    /** @param array<string,mixed> $item */
    private static function messageText(array $item): string
    {
        if (($item['role'] ?? 'assistant') !== 'assistant' || ! is_array($item['content'] ?? null)
            || ! in_array($item['phase'] ?? 'final_answer', ['commentary', 'final_answer'], true)) {
            throw new AiFailure('invalid');
        }
        $text = '';
        foreach ($item['content'] as $block) {
            if (($block['type'] ?? null) !== 'output_text' || ! is_string($block['text'] ?? null)) {
                throw new AiFailure('invalid');
            }
            $text .= $block['text'];
        }

        return $text;
    }

    private static function screen(string $text): void
    {
        AiSafety::check($text);
        foreach (self::UNSUPPORTED_CLAIMS as $pattern) {
            if (preg_match($pattern, $text)) {
                throw new AiFailure('unsafe');
            }
        }
        if (mb_strlen($text) > 4000 || preg_match('~(?:^|\s)/[a-z]|\b[\w-]+\.(?:com|net|org|io|et)\b|\b(?:i(?: have|.ve)?|successfully) (?:changed|saved|updated|uploaded|replaced|removed|deleted|paid|booked|approved|transferred|refunded|enabled|disabled|switched)|(?:booking|tutor|transaction) (?:id|#)\s*\d~iu', $text)) {
            throw new AiFailure('unsafe');
        }
    }
}
