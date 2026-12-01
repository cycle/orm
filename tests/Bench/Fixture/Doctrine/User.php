<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Bench\Fixture\Doctrine;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'users')]
class User
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;

    #[ORM\Column]
    public string $name;

    #[ORM\Column]
    public string $email;

    #[ORM\Column]
    public int $age;

    #[ORM\Column(name: 'created_at')]
    public \DateTimeImmutable $createdAt;

    /** @var Collection<int, Post> */
    #[ORM\OneToMany(targetEntity: Post::class, mappedBy: 'author', cascade: ['persist'])]
    public Collection $posts;

    public function __construct()
    {
        $this->posts = new ArrayCollection();
    }
}
