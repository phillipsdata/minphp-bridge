<?php

use Minphp\Container\Container;
use Minphp\Bridge\Initializer;

/**
 * @coversDefaultClass \Dispatcher
 */
class DispatcherTest extends PHPUnit_Framework_TestCase
{
    /**
     * @var Dispatcher
     */
    protected $dispatcher;

    /**
     * Set up
     */
    public function setUp()
    {
        $fixtureDir = dirname(__FILE__) . DIRECTORY_SEPARATOR . 'Fixtures'
            . DIRECTORY_SEPARATOR . 'App' . DIRECTORY_SEPARATOR;

        $init = Initializer::get();
        $container = new Container();


        $container->set('minphp.cache', function () {
            return ['enabled' => false];
        });
        $container->set('minphp.constants', function () use ($fixtureDir) {
            return [
                'ROOTWEBDIR' => $fixtureDir,
                'PLUGINDIR' => $fixtureDir . 'plugins' . DIRECTORY_SEPARATOR,
                'WEBDIR' => $fixtureDir,
                'APPDIR' => 'app' . DIRECTORY_SEPARATOR
            ];
        });
        $container->set('minphp.mvc', function () {
            return [
                'default_controller' => 'main',
                'default_structure' => 'structure',
                'default_view' => 'default',
                'view_extension' => '.pdt',
                'cli_render_views' => false,
                '404_forwarding' => false,
                'error_view' => 'errors'
            ];
        });
        $container->set('loader', function () {
            return Loader::get();
        });
        $container->set('view', $container->factory(function () {
            return new View();
        }));

        $init->setContainer($container);

        // Resolve classes and routes against the fixture application, as the Initializer would
        $appDir = $fixtureDir . 'app' . DIRECTORY_SEPARATOR;
        Loader::setDirectories([
            $appDir,
            'models' => $appDir . 'models' . DIRECTORY_SEPARATOR,
            'controllers' => $appDir . 'controllers' . DIRECTORY_SEPARATOR,
            'components' => $fixtureDir . 'components' . DIRECTORY_SEPARATOR,
            'helpers' => $fixtureDir . 'helpers' . DIRECTORY_SEPARATOR,
            'plugins' => $fixtureDir . 'plugins' . DIRECTORY_SEPARATOR,
        ]);
        if (!self::$autoloadRegistered) {
            spl_autoload_register([Loader::get(), 'autoload'], true, false);
            self::$autoloadRegistered = true;
        }

        Router::setWebDir('/');
        Router::setPluginDir($fixtureDir . 'plugins' . DIRECTORY_SEPARATOR);
        Router::setDefaultController('main');
        if (!self::$routeRegistered) {
            // Router::match() expects at least one route, as an application's routes config always gives it
            Router::route('^route-that-matches-nothing$', 'main');
            self::$routeRegistered = true;
        }
        Dispatcher::setRouter(Router::get());

        $this->dispatcher = new Dispatcher();

        foreach (self::$fixtureControllers as $class => $loadable) {
            Loader::autoload($loadable);
            $class::$requests = [];
        }
    }

    /**
     * @var bool Whether the Loader has been registered as an autoloader
     */
    private static $autoloadRegistered = false;

    /**
     * @var bool Whether a route has been registered with the Router
     */
    private static $routeRegistered = false;

    /**
     * @var array The fixture controllers that record the requests dispatched to them, keyed by class name,
     *  with the name the Loader autoloads them by
     */
    private static $fixtureControllers = [
        'AdminThings' => 'AdminThings',
        '_404' => '_404',
        'StrayController' => 'StrayController',
        'AdminWidgets' => 'my_plugin.AdminWidgets',
    ];

    /**
     * @covers ::dispatchCli
     * @dataProvider dispatchCliProvider
     */
    public function testDispatchCli(array $args, $uriStr)
    {
        /*
        $routerMock = $this->getMockBuilder('\Router')
            ->disableOriginalConstructor()
            ->getMock();
        $routerMock->expects($this->once())
            ->method('routesTo')
            ->with($uriStr);

        $this->dispatcher->setRouter($routerMock);
        $this->dispatcher->dispatchCli($args);
         *
         */
        $this->markTestIncomplete();
    }

    public function dispatchCliProvider()
    {
        return [
            [['index.php', 'a', 'b', 'c'], 'a/b/c/'],
            [['index.php', '-a', '--b', 'c'], '-a/--b/c/']
        ];
    }

    /**
     * A request dispatches to the controller it names canonically, in the application or in a plugin
     *
     * @covers ::dispatch
     * @covers ::validateController
     * @covers ::isFileWithin
     * @dataProvider dispatchProvider
     */
    public function testDispatch($uri, $class, $controller, $plugin)
    {
        Dispatcher::dispatch($uri);

        $this->assertCount(1, $class::$requests);

        $request = $class::$requests[0];
        $this->assertSame($controller, $request->controller);
        $this->assertSame($plugin, $request->plugin);
        $this->assertSame('index', $request->action);
        $this->assertFalse($request->is_cli);
    }

    public function dispatchProvider()
    {
        return [
            'application controller' => ['/admin_things/', 'AdminThings', 'admin_things', null],
            'application controller and action' => ['/admin_things/index/', 'AdminThings', 'admin_things', null],
            'application controller named by a number' => ['/404/', '_404', '404', null],
            'plugin controller' => ['/my_plugin/admin_widgets/', 'AdminWidgets', 'admin_widgets', 'my_plugin'],
            'plugin controller and action' => [
                '/my_plugin/admin_widgets/index/',
                'AdminWidgets',
                'admin_widgets',
                'my_plugin'
            ],
        ];
    }

    /**
     * A request that does not name the resolved controller canonically, or that resolves to a class outside
     * the requested plugin or the application's controllers directory, is not found and constructs nothing
     *
     * @covers ::dispatch
     * @covers ::validateController
     * @covers ::isFileWithin
     * @dataProvider dispatchNotFoundProvider
     */
    public function testDispatchNotFound($uri)
    {
        $exception = null;

        try {
            Dispatcher::dispatch($uri);
        } catch (Exception $e) {
            $exception = $e;
        }

        $this->assertNotNull($exception, 'Expected the request to throw');
        $this->assertSame(404, $exception->getCode());

        foreach (array_keys(self::$fixtureControllers) as $class) {
            $this->assertSame([], $class::$requests, $class . ' must not be constructed');
        }
    }

    public function dispatchNotFoundProvider()
    {
        return [
            'CamelCase' => ['/AdminThings/'],
            'lower camel case' => ['/adminThings/'],
            'capitalized file case' => ['/Admin_things/'],
            'CamelCase with an action' => ['/AdminThings/index/'],
            'application controller through a plugin' => ['/my_plugin/admin_things/'],
            'application controller through a plugin, CamelCase' => ['/my_plugin/AdminThings/'],
            'plugin controller, CamelCase' => ['/my_plugin/AdminWidgets/'],
            'plugin named non-canonically' => ['/My_plugin/admin_widgets/'],
            'parent directory as the plugin' => ['/../admin_things/'],
            'class outside the controllers directory' => ['/stray_controller/'],
            'class outside the controllers directory, through a plugin' => ['/my_plugin/stray_controller/'],
            'application controller named by a number, with an underscore' => ['/_404/'],
        ];
    }

    /**
     * @covers ::raiseError
     * @dataProvider raiseErrorProvider
     */
    public function testRaiseError($e, $type)
    {
        switch ($type) {
            case 'output':
                $this->expectOutputRegex('//i', $e->getMessage());
                Dispatcher::raiseError($e);
                break;
            case 'header':
                Dispatcher::raiseError($e);
                $this->assertTrue(headers_sent());
                break;
            case 'exception':
                $exception = null;

                $initializer = Initializer::get();
                $initializer->getContainer()->remove('minphp.mvc');
                $initializer->getContainer()->set('minphp.mvc', function () {
                    return [
                        'default_controller' => 'main',
                        'default_structure' => 'structure',
                        'default_view' => 'default',
                        'view_extension' => '.pdt',
                        'cli_render_views' => false,
                        '404_forwarding' => false,
                        'error_view' => 'nonexistentview'
                    ];
                });

                try {
                    Dispatcher::raiseError($e);
                } catch (Throwable $thrown) {
                    $exception = $thrown;
                } catch (Exception $thrown) {
                    $exception = $thrown;
                }

                $this->assertSame($e, $exception);
                break;
        }
    }

    public function raiseErrorProvider()
    {
        return [
            [new UnknownException('test error', 1, null, null, 0), 'output'],
            [new Exception('404', 404), 'header'],
            [new Exception('error'), 'exception'],
        ];
    }
    /**
     * @covers ::stripSlashes
     */
    public function testStripSlashes()
    {
        $str = "I'm a clean string.";
        $escaped = addslashes($str);

        Dispatcher::stripSlashes($escaped);
        $this->assertEquals($str, $escaped);
    }
}
