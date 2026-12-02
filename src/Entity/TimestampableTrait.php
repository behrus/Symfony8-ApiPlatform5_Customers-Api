<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Sets createdAt and updatedAt from one point in time. The using class declares the two properties
 * (their serialization groups differ) and needs #[ORM\HasLifecycleCallbacks].
 */
trait TimestampableTrait
{
    #[ORM\PrePersist]
    #[ORM\PreUpdate]
    public function updatedTimestamps(): void
    {
        $now = new \DateTimeImmutable();
        $this->updatedAt = $now;
        $this->createdAt ??= $now;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
