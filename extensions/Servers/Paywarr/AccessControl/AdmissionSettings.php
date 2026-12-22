<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Servers\Paywarr\AccessControl;

use App\Models\User;
use DomainException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Protected settings, outside the ordinary JSON backup and settings cache. */
final class AdmissionSettings
{
    public const FORM = 'shop_admission:form';

    public const MODES = ['public' => 'Public', 'application' => 'Application only', 'invite' => 'Invite only'];

    private static function row(string $key): Builder
    {
        return DB::table('properties')->where('model_type', 'paywarr')->where('model_id', 0)->where('key', $key);
    }

    private static function put(string $key, string $name, mixed $value): void
    {
        $json = json_encode($value, JSON_THROW_ON_ERROR);
        $row = self::row($key);
        if ($row->exists()) {
            $row->update(['value' => $json, 'updated_at' => now()]);
        } else {
            DB::table('properties')->insert(['key' => $key, 'model_type' => 'paywarr', 'model_id' => 0,
                'name' => $name, 'value' => $json, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** @return list<string> */
    public static function questions(string $lines): array
    {
        $questions = [];
        foreach (preg_split('/\R/u', $lines) ?: [] as $line) {
            $text = trim($line);
            if ($text === '') {
                continue;
            }
            if (count($questions) >= 5 || strlen($text) > 800 || is_numeric($text)
                || in_array($text, $questions, true)) {
                throw new DomainException('Enter up to five distinct questions, one per line.');
            }
            $questions[] = $text;
        }

        return $questions;
    }

    /** @return array{mode:string, open:bool, questions:list<string>, version:int} */
    public static function read(bool $lock = false): array
    {
        $query = self::row(self::FORM);
        $row = ($lock ? $query->lockForUpdate() : $query)->first(['value']);
        $mode = (new AdmissionStore)->mode();
        if (!isset(self::MODES[$mode])) {
            throw new DomainException('Shop access settings unavailable.');
        }
        if ($row === null) {
            return ['mode' => $mode, 'open' => false, 'questions' => [], 'version' => 0];
        }
        $form = json_decode((string) $row->value, true, 8, JSON_THROW_ON_ERROR);
        if (!is_array($form) || !is_bool($form['open'] ?? null) || !is_int($form['version'] ?? null)
            || $form['version'] < 1 || !is_array($form['questions'] ?? null) || !array_is_list($form['questions'])
            || array_filter($form['questions'], 'is_string') !== $form['questions']
            || self::questions(implode("\n", $form['questions'])) !== $form['questions']) {
            throw new DomainException('Invalid application settings.');
        }

        return ['mode' => $mode, 'open' => $form['open'], 'questions' => $form['questions'], 'version' => $form['version']];
    }

    public static function canConfigure(): bool
    {
        $user = Auth::user();

        return $user instanceof User && !session()->has('impersonating')
            && $user->hasPermission('admin.settings.update') && $user->hasPermission('admin.users.viewAny')
            && $user->hasPermission('admin.users.update') && $user->hasPermission('admin.users.create');
    }

    public static function save(string $mode, bool $open, string $lines, int $version, string $confirmation): void
    {
        if (!self::canConfigure() || !isset(self::MODES[$mode])) {
            throw new DomainException('Configuration denied.');
        }
        $questions = self::questions($lines);
        DB::transaction(function () use ($mode, $open, $questions, $version, $confirmation): void {
            $current = self::read(true);
            if ($current['version'] !== $version || ($current['mode'] !== $mode && $confirmation !== $mode)) {
                throw new DomainException('Confirm the new mode and refresh stale settings.');
            }
            self::put(self::FORM, 'Shop application form', ['open' => $open, 'questions' => $questions, 'version' => $version + 1]);
            self::put(AdmissionStore::MODE_KEY, 'Shop admission mode', $mode);
            self::audit('settings.' . $mode, null, $version + 1);
        });
    }

    /** Audit decision metadata only. Never record the submitted text, address or invitation secret. */
    public static function audit(string $action, ?string $email, int $version): void
    {
        DB::table('properties')->insert([
            'key' => 'shop_admission:audit:' . bin2hex(random_bytes(16)), 'model_type' => 'paywarr', 'model_id' => 0,
            'name' => 'Shop access event', 'created_at' => now(), 'updated_at' => now(),
            'value' => json_encode(['action' => $action, 'actor' => Auth::id(),
                'record' => $email === null ? null : AdmissionStore::key($email), 'version' => $version, 'at' => time()], JSON_THROW_ON_ERROR),
        ]);
    }

    /** Form labels are taken from the version the visitor actually saw. */
    public static function submit(string $email, array $answers, int $version): void
    {
        DB::transaction(function () use ($email, $answers, $version): void {
            $settings = self::read(true);
            // A full ordinary pool closes the form; pending applications already sent stay for review.
            if ($settings['mode'] !== 'application' || !$settings['open'] || $settings['version'] !== $version
                || !(new AdmissionSeats)->hasRoom('ordinary')
                || !array_is_list($answers) || count($answers) !== count($settings['questions'])) {
                throw new DomainException('Application form changed.');
            }
            $snapshot = [];
            foreach ($settings['questions'] as $index => $question) {
                $answer = $answers[$index];
                if (!is_string($answer) || trim($answer) === '') {
                    throw new DomainException('Answer required.');
                }
                $snapshot[$question] = trim($answer);
            }
            $record = AdmissionWorkflow::apply($settings['mode'], $settings['open'], $email, $snapshot, time());
            // Duplicate and new applications have exactly the same public response.
            (new AdmissionStore)->create($record);
        });
    }
}
