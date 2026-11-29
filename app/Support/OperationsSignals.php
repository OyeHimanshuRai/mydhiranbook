<?php
namespace App\Support;

/** Private, queue-independent signals. Never put exception messages or customer data here. */
class OperationsSignals
{
    public function alert(string $code): void
    {
        $this->write('alert-'.$this->key($code), fn ($previous) => [
            'code' => $code, 'first_at' => $previous['first_at'] ?? time(),
            'last_at' => time(), 'count' => ($previous['count'] ?? 0) + 1,
        ]);
    }

    public function heartbeat(string $name): void
    {
        $this->write('heartbeat-'.$this->key($name), fn () => ['at' => time()]);
    }

    public function task(string $name, bool $success): void
    {
        $this->write('task-'.$this->key($name), fn ($previous) => [
            'at' => time(), 'success' => $success,
            'last_success_at' => $success ? time() : ($previous['last_success_at'] ?? null),
        ]);
        if (!$success) { $this->alert('task-'.$this->key($name)); }
    }

    private function key(string $name): string
    {
        return preg_replace('/[^a-zA-Z0-9_-]/', '-', $name);
    }

    private function write(string $name, callable $update): void
    {
        $handle = null;
        try {
            $directory = config('operations.path');
            if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
                throw new \RuntimeException('Cannot create operations directory.');
            }
            $handle = fopen($directory.'/'.$name.'.json', 'c+');
            if (!$handle || !flock($handle, LOCK_EX)) { throw new \RuntimeException('Cannot lock operations signal.'); }
            chmod($directory.'/'.$name.'.json', 0600);
            $previous = json_decode(stream_get_contents($handle), true) ?: [];
            $data = json_encode($update($previous), JSON_THROW_ON_ERROR);
            rewind($handle);
            if (!ftruncate($handle, 0) || fwrite($handle, $data) !== strlen($data) || !fflush($handle)) {
                throw new \RuntimeException('Cannot persist operations signal.');
            }
        } catch (\Throwable $e) {
            // Logging through Laravel here would recurse into the error listener.
            error_log('MyDhiranBook operations signal could not be persisted.');
        } finally {
            if (is_resource($handle)) { flock($handle, LOCK_UN); fclose($handle); }
        }
    }
}
