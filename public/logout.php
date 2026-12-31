<?php

require __DIR__ . '/../app/bootstrap.php';

auth_logout();
redirigir('login.php');
