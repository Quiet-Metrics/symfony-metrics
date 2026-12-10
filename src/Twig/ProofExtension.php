<?php

declare(strict_types=1);

namespace QuietMetrics\Symfony\Twig;

use QuietMetrics\Symfony\Proof;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `{{ quiet_metrics_proof() }}` dans un gabarit Twig. Enregistrée par le
 * bundle seulement si Twig est installé : sans lui, ce fichier n'est jamais
 * chargé, et le service Proof s'appelle à la main.
 */
final class ProofExtension extends AbstractExtension
{
    public function __construct(private readonly Proof $proof) {}

    public function getFunctions(): array
    {
        return [new TwigFunction('quiet_metrics_proof', fn (): string => $this->proof->tag(), ['is_safe' => ['html']])];
    }
}
