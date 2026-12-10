<?php

declare(strict_types=1);

namespace QuietMetrics\Symfony\Tests;

use PHPUnit\Framework\TestCase;
use QuietMetrics\Client;
use QuietMetrics\Symfony\EventListener\TrackRequestListener;
use QuietMetrics\Symfony\Proof;
use QuietMetrics\Symfony\QuietMetricsBundle;
use QuietMetrics\Symfony\Twig\ProofExtension;
use QuietMetrics\Tracker;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * Preuve de rendu : la balise porte un jeton, et la page vue serveur de la
 * même requête porte le même jeton.
 */
final class ProofTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $pageviews = [];

    private function proof(?string $secret = 'qm_sec_test', ?RequestStack $requests = null): Proof
    {
        return new Proof(new Client('qm_pub_test', $secret, ['endpoint' => 'https://stats.example.org/api/v1/collect']), $requests);
    }

    /** La page vue qu'enverrait le listener pour cette requête. */
    private function terminate(Request $request): void
    {
        $tracker = new class implements Tracker
        {
            /** @var list<array<string, mixed>> */
            public array $pageviews = [];

            public function pageview(array $overrides = []): void
            {
                $this->pageviews[] = $overrides;
            }

            public function event(string $name, array $props = [], array $overrides = []): void {}
        };
        $kernel = new class implements HttpKernelInterface
        {
            public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): Response
            {
                return new Response;
            }
        };

        (new TrackRequestListener($tracker))->onKernelTerminate(new TerminateEvent($kernel, $request, new Response('<html></html>', 200, ['Content-Type' => 'text/html; charset=UTF-8'])));
        array_push($this->pageviews, ...$tracker->pageviews);
    }

    /** @return list<string> */
    private static function tokensIn(string $html): array
    {
        preg_match_all('/data-proof="([^"]+)"/', $html, $matches);

        return $matches[1];
    }

    public function test_the_tag_and_the_pageview_carry_the_same_token(): void
    {
        $request = Request::create('https://site.fr/tarifs');
        $proof = $this->proof();

        $html = $proof->tag($request).$proof->tag($request);
        $this->terminate($request);

        $this->assertStringContainsString('<script defer src="https://stats.example.org/qm.js" data-site="qm_pub_test" data-mode="confirm" data-proof="', $html);
        $tokens = self::tokensIn($html);
        $this->assertCount(2, $tokens);
        $this->assertSame($tokens[0], $tokens[1], 'un seul jeton par requête');
        $this->assertSame($tokens[0], $this->pageviews[0]['proof']);
    }

    public function test_a_page_without_the_tag_sends_no_proof(): void
    {
        $this->terminate(Request::create('https://site.fr/'));

        $this->assertCount(1, $this->pageviews);
        $this->assertArrayNotHasKey('proof', $this->pageviews[0]);
    }

    public function test_no_tag_without_a_secret_key(): void
    {
        $request = Request::create('https://site.fr/');

        $this->assertSame('', $this->proof(null)->tag($request));
        $this->terminate($request);
        $this->assertArrayNotHasKey('proof', $this->pageviews[0]);
    }

    public function test_no_tag_for_an_opted_out_visitor(): void
    {
        $this->assertSame('', $this->proof()->tag(Request::create('https://site.fr/', cookies: [Client::OPT_OUT_MARKER => '1'])));
        $this->assertSame('', $this->proof()->tag(Request::create('https://site.fr/?qm_ignore=1')));
    }

    public function test_two_requests_never_share_a_token(): void
    {
        $proof = $this->proof();

        $this->assertNotSame(self::tokensIn($proof->tag(Request::create('https://site.fr/')))[0], self::tokensIn($proof->tag(Request::create('https://site.fr/')))[0]);
    }

    public function test_without_a_request_argument_the_main_request_carries_the_token(): void
    {
        $main = Request::create('https://site.fr/');
        $stack = new RequestStack;
        $stack->push($main);
        $stack->push(Request::create('https://site.fr/_fragment'));

        $html = $this->proof(requests: $stack)->tag();
        $this->terminate($main);

        $this->assertSame(self::tokensIn($html)[0], $this->pageviews[0]['proof']);
        $this->assertSame('', $this->proof()->tag(), 'sans pile de requêtes ni argument, rien');
    }

    public function test_the_proof_service_is_public(): void
    {
        $container = $this->compile();

        $this->assertTrue($container->getDefinition(Proof::class)->isPublic());
    }

    public function test_the_bundle_boots_without_twig(): void
    {
        if (class_exists(Environment::class)) {
            $this->markTestSkipped('Twig est installé ici : le cas sans Twig ne se rejoue pas.');
        }

        $container = $this->compile();

        $this->assertTrue($container->has(Proof::class));
        $this->assertFalse($container->has(ProofExtension::class));
    }

    public function test_the_twig_function_renders_the_tag(): void
    {
        if (! class_exists(Environment::class)) {
            $this->markTestSkipped('Twig absent de ce paquet : la fonction ne se rejoue qu avec lui.');
        }

        $this->assertTrue($this->compile()->getDefinition(ProofExtension::class)->hasTag('twig.extension'));

        $main = Request::create('https://site.fr/');
        $stack = new RequestStack;
        $stack->push($main);
        $twig = new Environment(new ArrayLoader(['page' => '<head>{{ quiet_metrics_proof() }}</head>']), ['autoescape' => 'html']);
        $twig->addExtension(new ProofExtension($this->proof(requests: $stack)));

        $html = $twig->render('page');

        $this->assertStringContainsString('<head><script defer src="https://stats.example.org/qm.js"', $html);
        $this->assertSame(self::tokensIn($html)[0], $main->attributes->get(Proof::REQUEST_ATTRIBUTE));
    }

    private function compile(): ContainerBuilder
    {
        $container = new ContainerBuilder(new ParameterBag([
            'kernel.environment' => 'test',
            'kernel.debug' => false,
            'kernel.project_dir' => sys_get_temp_dir(),
            'kernel.build_dir' => sys_get_temp_dir(),
            'kernel.cache_dir' => sys_get_temp_dir(),
        ]));
        $extension = (new QuietMetricsBundle)->getContainerExtension();
        $container->registerExtension($extension);
        $container->loadFromExtension($extension->getAlias(), ['public_key' => 'qm_pub_test', 'secret_key' => 'qm_sec_test']);
        $container->getCompilerPassConfig()->setRemovingPasses([]);
        $container->compile();

        return $container;
    }
}
