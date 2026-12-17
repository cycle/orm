<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Bench\Fixture\Doctrine;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'posts')]
class Post
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'posts')]
    #[ORM\JoinColumn(name: 'user_id', nullable: false)]
    public User $author;

    #[ORM\Column]
    public string $title;

    #[ORM\Column]
    public string $body;

    #[ORM\Column(name: 'created_at')]
    public \DateTimeImmutable $createdAt;
}
