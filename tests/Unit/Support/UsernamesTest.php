<?php

namespace Tests\Unit\Support;

use App\Support\Usernames;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class UsernamesTest extends TestCase
{
    #[TestWith(['Maria Clara', 'NC Tubigon', 'mariaclarancTubigon'])]
    #[TestWith(['Maria Clara', 'BPO', 'mariaclarabpo'])]
    #[TestWith(['Maria Clara', 'NC BPO', 'mariaclarancbpo'])]
    #[TestWith(['Rosario Lim', '', 'rosariolim'])]
    #[TestWith(['José Peña Jr.', 'NC Pres. Carlos P. Garcia', 'josepenajrncPresCarlosPGarcia'])]
    #[TestWith(['', 'NC Tubigon', ''])]
    public function test_username_is_the_name_then_the_area(string $name, string $area, string $expected): void
    {
        $this->assertSame($expected, Usernames::suggest($name, $area));
    }

    public function test_number_is_added_when_the_username_is_taken(): void
    {
        $this->assertSame('rosariolim3', Usernames::suggest('Rosario Lim', '', ['RosarioLim', 'rosariolim2']));
    }
}
