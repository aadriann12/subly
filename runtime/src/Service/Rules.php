<?php

namespace App\Service;

use Symfony\Component\Process\Process;

final readonly class Rules
{
    public function __construct(private string $project)
    {
    }

    // Share Zod, Decimal and civil-date rules with the offline preview.
    // No HTTP listener, shell interpolation, inherited secrets or database access.
    public function run(string $task, array $payload = []): array
    {
        $env = array_fill_keys(array_keys(getenv() + $_SERVER + $_ENV), false);
        $env['PATH'] = getenv('PATH');
        $process = new Process(
            ['node', $this->project.'/var/rules/runtime/rules.js'],
            $this->project,
            $env,
            json_encode([$task,$payload], JSON_THROW_ON_ERROR),
            12
        );
        $process->run();
        if (!$process->isSuccessful()) {
            throw new Problem(503);
        }
        $result = json_decode($process->getOutput(), true, 64, JSON_THROW_ON_ERROR);
        if (isset($result['error'])) {
            throw new Problem($result['error']);
        }
        return $result;
    }
}
