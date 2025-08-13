<?php

// This file has intentional PHPCS violations to understand the message structure

class badClass
{
    public function badFunction($param1, $param2)
    {
        if ($param1 == true) {
            echo"Hello World";
        }
        $array = array(1,2,3);
        return$array;
    }
}
