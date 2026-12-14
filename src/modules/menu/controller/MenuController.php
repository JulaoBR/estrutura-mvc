<?php

namespace src\modules\menu\controller;

use core\Response;
use src\modules\menu\services\MenuService;

class MenuController
{
    public function index(): void
    {
        Response::ok(MenuService::menu());
    }
}
