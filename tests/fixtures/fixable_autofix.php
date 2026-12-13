<?php

namespace SentinelFixture;

class FixableFormatting
{
    public function calculate(int $first, int $second): int
    {
        $value=$first+$second;
        if($value>10){
            return$value;
        }

        return 0;
    }
}
