<?php

/**
 * A controller of the application, dispatched by its canonical name "admin_things"
 */
class AdminThings extends Controller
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
