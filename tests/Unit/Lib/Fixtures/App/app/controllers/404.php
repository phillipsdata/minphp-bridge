<?php

/**
 * A controller whose name begins with a digit, dispatched by its canonical name "404"
 */
class _404 extends Controller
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
