<?php

namespace Rt\OctopusAPI\Dto\Traits;

use DateTime;
use DateTimeInterface;
use Exception;

/**
 * Trait ValidDatesTrait
 * @package Rt\OctopusAPI\Dto\Traits
 */
trait ValidDatesTrait
{
    /**
     * @var DateTime|null
     */
    protected DateTime|null $validFrom = null;

    /**
     * @var DateTime|null
     */
    protected DateTime|null $validTo = null;

    /**
     * @param array $data
     * @return void
     * @throws Exception
     */
    protected function populateValidFromValidTo(array $data): void
    {
        $this->validFrom = null;
        $this->validTo = null;
        if (!empty($data['valid_from'])) {
            $this->validFrom = new DateTime($data['valid_from']);
        }
        if (!empty($data['valid_to'])) {
            $this->validTo = new DateTime($data['valid_to']);
        }
    }

    /**
     * @return DateTime|null
     */
    public function getValidFrom(): ?DateTime
    {
        return $this->validFrom;
    }

    /**
     * @return DateTime|null
     */
    public function getValidTo(): ?DateTime
    {
        return $this->validTo;
    }

    /**
     * Whether the given instant falls within this period. As with the Octopus API, valid_from is inclusive and
     * valid_to is exclusive; a null valid_from or valid_to means the period is unbounded at that end.
     *
     * @param DateTimeInterface $date
     * @return bool
     */
    public function isValidForDateTime(DateTimeInterface $date): bool
    {
        if ($this->getValidFrom() !== null && $date < $this->getValidFrom()) {
            return false;
        }

        if ($this->getValidTo() !== null && $date >= $this->getValidTo()) {
            return false;
        }

        return true;
    }
}
