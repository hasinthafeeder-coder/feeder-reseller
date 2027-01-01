<?php

namespace Tests\Feature\Security;

use Tests\TestCase;

class SecretEnvFilesAreNotTrackedTest extends TestCase
{
    public function test_secret_env_files_are_not_tracked(): void
    {
        $output = [];
        $exit = 0;
        exec('git -C '.escapeshellarg(base_path()).' ls-files', $output, $exit);
        $this->assertSame(0, $exit);

        $this->assertNotContains('.env', $output);
        $this->assertContains('.env.example', $output);

        foreach ($output as $path) {
            $this->assertFalse(
                str_starts_with((string) $path, '.env.') && $path !== '.env.example',
                'Tracked secret env file: '.$path
            );
        }
    }
}
