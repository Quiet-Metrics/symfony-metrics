<?php

declare(strict_types=1);

namespace QuietMetrics\Symfony;

use QuietMetrics\Client;
use QuietMetrics\Symfony\EventListener\OptOutListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Preuve de rendu : la balise écrite dans la page porte un jeton que le
 * navigateur renverra, et la page vue serveur de la même requête porte ce
 * jeton. La page vue devient alors « confirmée par le navigateur ».
 *
 * Option du site : appeler la fonction Twig `quiet_metrics_proof()` (ou ce
 * service à la main) EST l'activation, aucune clé de configuration.
 */
final class Proof
{
    /** Attribut de requête où le jeton attend la page vue de kernel.terminate. */
    public const REQUEST_ATTRIBUTE = '_quiet_metrics_proof';

    public function __construct(private readonly Client $client, private readonly ?RequestStack $requests = null) {}

    /**
     * La balise, ou une chaîne vide sans clé secrète, sans requête ou pour un
     * visiteur exclu. Sans argument, la requête PRINCIPALE : c'est elle que
     * mesure TrackRequestListener, même si la balise est rendue dans une
     * sous-requête. Un seul jeton par requête.
     */
    public function tag(?Request $request = null): string
    {
        $request ??= $this->requests?->getMainRequest();
        if ($request === null || OptOutListener::isOptedOut($request)) {
            return '';
        }

        $token = $request->attributes->get(self::REQUEST_ATTRIBUTE);
        if (! \is_string($token)) {
            $token = $this->client->newProofToken();
            if ($token === null) {
                return '';
            }
            $request->attributes->set(self::REQUEST_ATTRIBUTE, $token);
        }

        return $this->client->proofTag($token);
    }
}
