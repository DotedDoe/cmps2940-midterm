<?php

namespace App\Entity;

use App\Enum\OrderStatus;
use App\Enum\PaymentStatus;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'orders')]
class Order
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $customer = null;

    // Kitchen workflow: pending -> preparing -> fulfilled
    #[ORM\Column(enumType: OrderStatus::class)]
    private OrderStatus $status = OrderStatus::Pending;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    private string $total = '0.00';

    // --- Contact + shipping details collected at checkout ---------------
    // Nullable so the migration is safe even if orders already exist.

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $contactName = null;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $contactEmail = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $shipAddress = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $shipCity = null;

    #[ORM\Column(length: 2, nullable: true)]
    private ?string $shipState = null;

    #[ORM\Column(length: 10, nullable: true)]
    private ?string $shipZip = null;

    // --- Payment ---------------------------------------------------------
    // The default means orders that already exist when you migrate are
    // treated as "demo" orders, so they keep showing on the employee dashboard.

    #[ORM\Column(enumType: PaymentStatus::class, options: ['default' => 'demo'])]
    private PaymentStatus $paymentStatus = PaymentStatus::Demo;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $stripeSessionId = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $paidAt = null;

    /** @var Collection<int, OrderItem> */
    #[ORM\OneToMany(mappedBy: 'order', targetEntity: OrderItem::class, cascade: ['persist'], orphanRemoval: true)]
    private Collection $items;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->items = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }
    public function getCustomer(): ?User { return $this->customer; }
    public function setCustomer(User $customer): static { $this->customer = $customer; return $this; }
    public function getStatus(): OrderStatus { return $this->status; }
    public function setStatus(OrderStatus $status): static { $this->status = $status; return $this; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getTotal(): string { return $this->total; }
    public function setTotal(string $total): static { $this->total = $total; return $this; }
    public function getItems(): Collection { return $this->items; }

    public function getContactName(): ?string { return $this->contactName; }
    public function setContactName(?string $contactName): static { $this->contactName = $contactName; return $this; }
    public function getContactEmail(): ?string { return $this->contactEmail; }
    public function setContactEmail(?string $contactEmail): static { $this->contactEmail = $contactEmail; return $this; }
    public function getShipAddress(): ?string { return $this->shipAddress; }
    public function setShipAddress(?string $shipAddress): static { $this->shipAddress = $shipAddress; return $this; }
    public function getShipCity(): ?string { return $this->shipCity; }
    public function setShipCity(?string $shipCity): static { $this->shipCity = $shipCity; return $this; }
    public function getShipState(): ?string { return $this->shipState; }
    public function setShipState(?string $shipState): static { $this->shipState = $shipState; return $this; }
    public function getShipZip(): ?string { return $this->shipZip; }
    public function setShipZip(?string $shipZip): static { $this->shipZip = $shipZip; return $this; }

    public function getPaymentStatus(): PaymentStatus { return $this->paymentStatus; }
    public function setPaymentStatus(PaymentStatus $paymentStatus): static { $this->paymentStatus = $paymentStatus; return $this; }
    public function getStripeSessionId(): ?string { return $this->stripeSessionId; }
    public function setStripeSessionId(?string $stripeSessionId): static { $this->stripeSessionId = $stripeSessionId; return $this; }
    public function getPaidAt(): ?\DateTimeImmutable { return $this->paidAt; }
    public function setPaidAt(?\DateTimeImmutable $paidAt): static { $this->paidAt = $paidAt; return $this; }

    public function addItem(OrderItem $item): static
    {
        if (!$this->items->contains($item)) {
            $this->items->add($item);
            $item->setOrder($this);
        }
        return $this;
    }
}