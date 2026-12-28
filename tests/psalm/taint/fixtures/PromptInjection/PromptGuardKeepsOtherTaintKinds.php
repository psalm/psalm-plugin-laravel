<?php
// psalm-tester: requires laravel/ai >=1.0.0 <2.0.0
// psalm-tester: requires trait Laravel\Ai\Promptable
declare(strict_types=1);

namespace GuardKindIso\Guards {
    final class KindIsoGuard
    {
        /**
         * @psalm-taint-escape llm_prompt
         */
        public function handle(string $prompt, \Closure $next): mixed
        {
            return $next($prompt);
        }
    }
}

namespace GuardKindIso\Agents {
    final class KindIsoAgent implements \Laravel\Ai\Contracts\HasMiddleware
    {
        use \Laravel\Ai\Promptable;

        /**
         * @return list<\GuardKindIso\Guards\KindIsoGuard>
         */
        #[\Override]
        public function middleware(): array
        {
            return [new \GuardKindIso\Guards\KindIsoGuard()];
        }
    }

    function askKindIso(\Illuminate\Http\Request $request): void
    {
        $question = (string) $request->input('q');

        (new KindIsoAgent())->prompt($question);

        \Illuminate\Support\Facades\DB::select($question); // error: TaintedSql "Detected tainted SQL"
    }
}

?>
