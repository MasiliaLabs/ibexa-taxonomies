<?php

declare(strict_types=1);

namespace Masilia\IbexaTaxonomies\Tests\Bundle;

use Masilia\Bundle\IbexaTaxonomies\Controller\TaxonomiesApiController;
use Masilia\Bundle\IbexaTaxonomies\Controller\TaxonomyTreeApiController;
use Masilia\Bundle\IbexaTaxonomies\EventListener\CsrfTokenSubscriber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/** The writes of both controllers of the taxonomy API need the CSRF token of the admin; nothing else is touched. */
final class CsrfTokenSubscriberTest extends TestCase
{
    private const string INTENTION = 'rest';

    private CsrfTokenSubscriber $subscriber;

    protected function setUp(): void
    {
        $tokens = $this->createStub(CsrfTokenManagerInterface::class);
        $tokens->method('isTokenValid')->willReturnCallback(static fn (CsrfToken $token): bool => $token->getId() === self::INTENTION && $token->getValue() === 'good');
        $this->subscriber = new CsrfTokenSubscriber($tokens, self::INTENTION);
    }

    /** @return iterable<string, array{class-string}> */
    public static function controllers(): iterable
    {
        yield 'the entries API' => [TaxonomiesApiController::class];
        yield 'the tree API' => [TaxonomyTreeApiController::class];
    }

    /** @param class-string $controller */
    #[DataProvider('controllers')]
    public function testAReadPasses(string $controller): void
    {
        $event = $this->event($controller, 'GET');

        $this->subscriber->onController($event);

        self::assertIsArray($event->getController(), 'the controller was not replaced');
    }

    /** @param class-string $controller */
    #[DataProvider('controllers')]
    public function testAWriteWithoutATokenOrWithARefusedOneIsAnswered403(string $controller): void
    {
        foreach ([null, 'bad'] as $token) {
            $event = $this->event($controller, 'POST', $token);

            $this->subscriber->onController($event);

            $response = ($event->getController())();
            self::assertInstanceOf(JsonResponse::class, $response);
            self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
            self::assertStringContainsString('"csrf"', (string) $response->getContent());
        }
    }

    /** @param class-string $controller */
    #[DataProvider('controllers')]
    public function testAWriteWithAValidTokenPasses(string $controller): void
    {
        foreach (['POST', 'PUT', 'DELETE'] as $method) {
            $event = $this->event($controller, $method, 'good');

            $this->subscriber->onController($event);

            self::assertIsArray($event->getController(), $method.': the controller was not replaced');
        }
    }

    public function testAnotherControllerIsNotTouched(): void
    {
        $event = $this->event(OtherController::class, 'POST');
        $before = $event->getController();

        $this->subscriber->onController($event);

        self::assertSame($before, $event->getController());
    }

    /** @param class-string $controller */
    private function event(string $controller, string $method, ?string $token = null): ControllerEvent
    {
        $instance = (new ReflectionClass($controller))->newInstanceWithoutConstructor();
        $action = $instance instanceof TaxonomiesApiController ? 'create' : 'move';
        $request = Request::create('/api/masilia/taxonomies/tree/topics/move', $method);
        if ($token !== null) {
            $request->headers->set(CsrfTokenSubscriber::HEADER, $token);
        }

        return new ControllerEvent($this->createStub(HttpKernelInterface::class), [$instance, $action], $request, HttpKernelInterface::MAIN_REQUEST);
    }
}

/** @internal a controller of another bundle */
final class OtherController
{
    public function move(): void
    {
    }
}
