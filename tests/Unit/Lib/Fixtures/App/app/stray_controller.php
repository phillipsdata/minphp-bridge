<?php

/**
 * A class with a controller's interface that is autoloadable but not declared in the controllers directory,
 * so the Dispatcher must not dispatch to it
 */
class StrayController extends Controller
{
    /**
     * @var array Every instance the Dispatcher constructed
     */
    public static $requests = [];

    public function __construct($controller = null, $action = null, $isCli = false)
    {
        parent::__construct();
        static::$requests[] = $this;
    }

    public function index()
    {
        // Skip rendering
        return false;
    }
}
