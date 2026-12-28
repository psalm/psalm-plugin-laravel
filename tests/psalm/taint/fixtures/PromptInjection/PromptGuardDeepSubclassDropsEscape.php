<?php
// psalm-tester: requires laravel/ai >=1.0.0 <2.0.0
// psalm-tester: requires trait Laravel\Ai\Promptable
declare(strict_types=1);

namespace GuardDeepGuard\Guards {
    class DeepGuardTrusted
    {
        /**
         * @psalm-taint-escape llm_prompt
         */
        public function handle(\Laravel\Ai\Prompts\AgentPrompt $prompt, \Closure $next): mixed
        {
            return $next($prompt);
        }
    }

    class DeepGuardLevel2 extends DeepGuardTrusted {}

    class DeepGuardLevel3 extends DeepGuardLevel2 {}

    final class DeepGuardLevel4 extends DeepGuardLevel3
    {
        #[\Override]
        public function handle(\Laravel\Ai\Prompts\AgentPrompt $prompt, \Closure $next): mixed
        {
            return $next($prompt);
        }
    }
}

namespace GuardDeepGuard\Agents {
    final class DeepGuardAgent implements \Laravel\Ai\Contracts\HasMiddleware
    {
        use \Laravel\Ai\Promptable;

        /**
         * @return list<\GuardDeepGuard\Guards\DeepGuardTrusted>
         */
        #[\Override]
        public function middleware(): array
        {
            return [new \GuardDeepGuard\Guards\DeepGuardLevel4()];
        }
    }

    function askDeepGuard(\Illuminate\Http\Request $request): \Laravel\Ai\Responses\AgentResponse
    {
        return (new DeepGuardAgent())->prompt((string) $request->input('q')); // error: TaintedLlmPrompt "Detected tainted LLM prompt"
    }
}

?>
