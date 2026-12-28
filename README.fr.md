# quiet-metrics/symfony-metrics

![Quiet Metrics : bundle Symfony](art/banner.png)

> 🇬🇧 [English version](README.md)

Bundle Symfony (6.4, 7.4 et 8, PHP >= 8.3, ou >= 8.4 avec Symfony 8) du SDK PHP [Quiet Metrics](https://quietmetrics.dev) : mesure d'audience sans cookie d'identification ni de traçabilité, 100 % côté serveur, imblocable par les adblockers. Les pages vues partent automatiquement en `kernel.terminate`, sans JavaScript et sans jamais ralentir le site.

## Installation

```bash
composer require quiet-metrics/symfony-metrics
```

Avec Symfony Flex, le bundle est enregistré automatiquement (type `symfony-bundle`). Sans Flex, ajoutez-le à `config/bundles.php` :

```php
// config/bundles.php
return [
    // ...
    QuietMetrics\Symfony\QuietMetricsBundle::class => ['all' => true],
];
```

## Mettre à jour

Chaque version mineure 0.x du bundle exige la version mineure correspondante du SDK cœur `quiet-metrics/php-metrics` : montez les deux ensemble, et eux seuls.

```bash
composer require quiet-metrics/symfony-metrics:^0.7 --no-update
composer update quiet-metrics/symfony-metrics quiet-metrics/php-metrics
```

Un simple `composer require` échoue, car le SDK cœur est verrouillé dans `composer.lock`. Le message d'erreur de Composer propose alors `-W`, qui met à jour toutes les dépendances du projet ; `-w` monterait aussi des composants Symfony. Lisez le [CHANGELOG](CHANGELOG.md) avant de monter : il signale les changements dans ce qui est compté.

## Configuration

L'alias de configuration est `quiet_metrics`.

```yaml
# config/packages/quiet_metrics.yaml
quiet_metrics:
    public_key: '%env(QUIET_METRICS_PUBLIC_KEY)%'   # clé publique du site (obligatoire)
    secret_key: '%env(QUIET_METRICS_SECRET_KEY)%'   # indispensable en envoi serveur : signe chaque hit (HMAC)

    # endpoint: 'https://quietmetrics.dev/api/v1/collect'  # défaut : endpoint SaaS Quiet Metrics du SDK cœur
    # trust_proxy_headers: true   # application derrière un reverse proxy (X-Forwarded-For / X-Forwarded-Proto)
    # auto_pageview: false        # désactive la pageview automatique (événements manuels uniquement)
    # seo_crawl: '%env(bool:QUIET_METRICS_SEO_CRAWL)%'   # preuve de propriété du crawl SEO (voir plus bas)
```

```bash
# .env.local
QUIET_METRICS_PUBLIC_KEY=qm_pub_xxx
QUIET_METRICS_SECRET_KEY=qm_sec_xxx
```

> **Pourquoi la clé secrète compte.** Elle active le mode signé, seul cas où
> l'IP et le User-Agent du visiteur transmis par votre serveur font foi. Sans
> elle, chaque hit est attribué à l'IP de votre serveur : tous vos visiteurs
> n'en compteraient qu'un seul.

## Usage

Les pageviews des réponses HTML, y compris les erreurs, partent toutes seules : rien à faire.

Pour les événements personnalisés, injectez `QuietMetrics\Tracker`, l'interface qu'implémente le client du SDK cœur câblé par le bundle (`QuietMetrics\Client` avant la version 0.5.0) :

```php
use QuietMetrics\Tracker;
use Symfony\Component\HttpFoundation\Response;

final class CheckoutController
{
    public function __construct(private readonly Tracker $quietMetrics) {}

    public function confirm(): Response
    {
        $this->quietMetrics->event('achat', ['montant' => 49, 'plan' => 'pro']);
        // ...
    }
}
```

Avec `auto_pageview: false`, vous gardez la main sur les pages vues :

```php
// Contexte (URL, referrer, IP, User-Agent, langue) déduit de la requête
// courante, surchargeable clé par clé :
$this->quietMetrics->pageview();
$this->quietMetrics->pageview(['url' => 'https://monsite.fr/merci']);
```

### Dans vos tests

Remplacez le service `QuietMetrics\Tracker` par votre propre implémentation pour vérifier vos événements sans réseau. Le client est `final` : on ne l'étend pas, on remplace l'interface qu'il implémente.

```yaml
# config/services_test.yaml
services:
    QuietMetrics\Tracker:
        class: App\Tests\Double\RecordingTracker
```

## S'exclure de la mesure

Un visiteur peut demander à ne plus être compté, sans compte et sans écrire à personne : il visite une page de votre site avec `?qm_ignore=1`, et `?qm_ignore=0` le remet dans la mesure.

```
https://monsite.fr/?qm_ignore=1     ne plus être compté
https://monsite.fr/?qm_ignore=0     être compté à nouveau
```

Le marqueur est un **cookie propriétaire de votre site**, nommé `qm_ignore` et valant `1` (`path=/`, `samesite=lax`, `secure` en https, cinq ans). Un listener dédié, `OptOutListener`, s'en charge sur la requête courante. Il est enregistré **quelle que soit la valeur d'`auto_pageview`** : un refus ne dépend pas d'une option de mesure. Rien à câbler.

Il ne contient aucun identifiant (sa valeur est la même chez tout le monde), il n'est jamais transmis à Quiet Metrics, et il n'existe que pour arrêter la mesure : c'est un marqueur de refus, pas un traceur. Le tracker JS écrit en plus la même valeur en `localStorage`, mais un SDK serveur ne lit que le cookie : une seule visite suffit donc pour les deux modes de suivi.

## Continuité de visite

Quand l'empreinte visiteur change en cours de visite (4G puis wifi), la même personne compterait sinon pour deux visiteurs uniques le même jour. Un second **cookie propriétaire de votre site** ferme cet écart : `qm_visit`, valant `1` (`path=/`, `samesite=lax`, `secure` en https), sur une fenêtre glissante de dix minutes repoussée à chaque hit mesuré. Chaque hit reporte dans la clé `c` du payload s'il était déjà là.

Sa valeur est constante, la même chez tout le monde : elle n'identifie personne, elle dit seulement qu'une visite est déjà en cours sur ce navigateur. Il n'est jamais écrit chez quelqu'un qui a posé le marqueur d'exclusion, ni quand rien n'est mesuré. Un `VisitListener` dédié l'écrit sur `kernel.response`, sur les requêtes dont `TrackRequestListener` envoie la page vue sur `kernel.terminate`. À la différence d'`OptOutListener`, il n'est enregistré que si `auto_pageview` est actif : un refus ne dépend pas d'une option de mesure, une continuité de mesure, si.

À savoir si votre site est mis en cache : une réponse mesurée porte désormais un en-tête `Set-Cookie`, que certains reverse proxys et CDN prennent comme une raison de ne pas stocker la réponse.

## Crawl SEO

L'onglet SEO de Quiet Metrics n'explore qu'un site qui prouve appartenir au compte qui l'a déclaré. Avec la clé secrète configurée, activez l'option et le bundle sert cette preuve automatiquement sur `/.well-known/quietmetrics.json` :

```yaml
# config/packages/quiet_metrics.yaml
quiet_metrics:
    # ...
    seo_crawl: '%env(bool:QUIET_METRICS_SEO_CRAWL)%'
```

```bash
# .env (défaut versionné, éteint)
QUIET_METRICS_SEO_CRAWL=false
# .env.local (ou l'environnement du serveur)
QUIET_METRICS_SEO_CRAWL=true
```

Déclarez le défaut dans `.env` : `%env()%` échoue à l'exécution sur une variable absente. Le document vaut `{"site_verification":["<jeton>"]}`, où le jeton est un HMAC-SHA256 calculé avec votre clé **secrète** (jamais la clé elle-même ; la clé publique ne conviendrait pas, puisqu'elle se lit dans le HTML de vos pages).

`SiteVerificationListener` répond sur `kernel.request`, avant le routeur, aux seuls `GET` et `HEAD` sur ce chemin exact et à la requête principale uniquement, avec `Content-Type: application/json` et `Cache-Control: no-store` : aucune route à déclarer. Éteint par défaut : sans `seo_crawl`, ou sans `secret_key`, il laisse passer toutes les requêtes sans y toucher, le chemin appartient à votre application (son 404, ou sa propre route), et aucun crawl n'a lieu.

## Comment ça marche

- L'envoi a lieu sur `kernel.terminate` : la réponse est déjà partie chez le visiteur, aucune latence perçue. Le client du SDK cœur est lui-même non bloquant (socket write-and-forget, repli cURL avec timeout court, échecs silencieux) : l'analytics ne casse jamais le site hôte.
- Le contexte est lu depuis l'objet `Request` (jamais les superglobales) : correct sous RoadRunner et FrankenPHP, dans les tests, et aligné sur les trusted proxies configurés dans l'application hôte.
- Avec `secret_key`, chaque envoi est signé HMAC-SHA256 (en-têtes `X-QM-Timestamp` et `X-QM-Signature`) ; l'IP et le User-Agent du visiteur transmis par le SDK font alors foi côté collecte.
- Seul ce que la plateforme lit est transmis : l'adresse de la page réduite à son origine, à son chemin et aux paramètres `utm_source`, `utm_medium`, `utm_campaign` et `ref` ; le référent réduit à son origine.

Les pages vues automatiques sont les documents HTML/XHTML affichés en réponse à un `GET`, y compris les erreurs 404/500. Les redirections, réponses vides (204/205), PDF, JSON et pièces jointes sont exclus, ainsi que l’AJAX, les préchargements annoncés et les visiteurs exclus.

À partir de la version **0.4.0**, `track_404: true` active en plus un événement `404` avec le chemin de la page. Cette option est désactivée par défaut : chaque événement supplémentaire consomme le quota. Activez-la côté serveur ou via `data-404` dans le script sur une même page, pour éviter un double événement. Le suivi ne voit pas les pages servies par un cache qui contourne PHP.

## Sécurité

Une faille à signaler ? En privé, comme l'explique [SECURITY.md](SECURITY.md).

## Licence

MIT. Un produit [QuietSystems](https://quietsystems.dev) pour [Quiet Metrics](https://quietmetrics.dev).
