<?php

namespace FreePBX\modules\Googlecontacts;

use FreePBX;
use FreePBX\Job\TaskInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class Job implements TaskInterface
{
    public static function run(InputInterface $input, OutputInterface $output)
    {
        $succeeded = true;
        foreach (FreePBX::Googlecontacts()->syncService()->syncAll() as $email => $outcome) {
            if (is_string($outcome)) {
                $succeeded = false;
                $output->writeln("$email: $outcome");
            } else {
                $output->writeln("$email: $outcome->added added, $outcome->updated updated, $outcome->removed removed");
            }
        }

        return $succeeded;
    }
}
