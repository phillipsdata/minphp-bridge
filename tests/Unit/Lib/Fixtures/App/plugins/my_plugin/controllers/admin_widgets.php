<?php

/**
 * A controller of the my_plugin plugin, dispatched by its canonical name "my_plugin/admin_widgets"
 */
class AdminWidgets extends Controller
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
