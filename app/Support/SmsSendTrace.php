<?php

namespace App\Support;

class SmsSendTrace
{
    /** @var list<string> */
    private array $steps = [];

    public function reset(): void
    {
        $this->steps = [];
    }

    public function add(string $step): void
    {
        $this->steps[] = now()->format('H:i:s').'  '.$step;
    }

    /**
     * @return list<string>
     */
    public function steps(): array
    {
        return $this->steps;
    }

    public function text(): string
    {
        return implode("\n", $this->steps);
    }
}
