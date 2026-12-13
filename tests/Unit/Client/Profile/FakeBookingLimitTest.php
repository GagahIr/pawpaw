<?php

namespace Tests\Unit\Client\Profile;

use App\Http\Middleware\CheckFakeBookingLimit;
use Illuminate\Container\Container;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;

#[Group('fixed-modules')]
class FakeBookingLimitTest extends TestCase
{
    public static function counts(): array
    {
        return [[0, false], [2, false], [3, false], [4, false], [5, true], [6, true]];
    }

    #[DataProvider('counts')]
    public function test_tc_prof_005_006_middleware_enforces_threshold_without_database(int $count, bool $blocked): void
    {
        $previous = Container::getInstance();
        $container = new Container;
        Container::setInstance($container);
        $redirect = $this->createMock(Redirector::class);
        $redirect->expects($blocked ? $this->once() : $this->never())
            ->method('route')->with('client.blocked-account')
            ->willReturn(new RedirectResponse('/client-blocked-account'));
        $container->instance('redirect', $redirect);
        $request = Request::create('/clinic');
        $request->setUserResolver(fn () => (object) ['userClient' => (object) ['count_fake_booking' => $count]]);
        $called = false;

        try {
            $response = (new CheckFakeBookingLimit)->handle($request, function () use (&$called): Response {
                $called = true;

                return new Response('allowed');
            });
            $this->assertSame(! $blocked, $called);
            $this->assertSame($blocked ? 302 : 200, $response->getStatusCode());
            if ($blocked) {
                $this->assertSame('/client-blocked-account', $response->headers->get('Location'));
            }
        } finally {
            Container::setInstance($previous);
        }
    }
}
