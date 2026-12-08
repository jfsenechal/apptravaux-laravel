<?php

declare(strict_types=1);

namespace App\Notifications\Interventions;

use App\Models\Intervention;
use App\Models\User;
use Carbon\CarbonInterface;

final class InterventionDecided extends InterventionNotification
{
    public const string ACCEPTED = 'acceptée';

    public const string REFUSED = 'refusée';

    public const string POSTPONED = 'reportée';

    public function __construct(
        Intervention $intervention,
        User $actor,
        public readonly string $result,
        public readonly ?string $message = null,
        public readonly ?CarbonInterface $executionOn = null,
    ) {
        parent::__construct($intervention, $actor);
    }

    public function subject(): string
    {
        return $this->intervention->title.' a été '.$this->result;
    }

    protected function lines(): array
    {
        $first = sprintf("Votre demande d'intervention %s a été %s", $this->intervention->title, $this->result);

        if ($this->executionOn instanceof CarbonInterface) {
            $first .= ' au '.$this->executionOn->format('d-m-Y');
        }

        return array_values(array_filter([$first, $this->message], filled(...)));
    }

    protected function showsLink(): bool
    {
        return $this->result !== self::REFUSED;
    }
}
