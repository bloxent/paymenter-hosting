<?php

namespace Paymenter\Extensions\Servers\BloxentHosting\Hosts;

use Paymenter\Extensions\Servers\BloxentHosting\Host;
use Paymenter\Extensions\Servers\BloxentHosting\Models\Account;
use Paymenter\Extensions\Servers\BloxentHosting\Refused;

/** Accounts on a Jellyfin server. */
class Jellyfin extends Host
{
    public const string NAME = 'Jellyfin';

    public const string HELP = 'In Jellyfin under Dashboard, API Keys: make a key for the shop. Sell only what you may share: your own recordings, or what you have the rights for.';

    public const string AT = 'https://media.example.com';

    public const array FIELDS = ['key' => ['API key', 'password', '']];

    public const array SELLS = ['screens' => ['Screens at once', '0: as many as they like.', 2], 'saves' => ['Customers may download', '', false], 'converts' => ['The server may convert videos', 'It needs much power for that.', true]];

    public const array CAN = ['word'];

    private function ask(string $how, string $do, ?array $with = null): mixed
    {
        $said = $this->send(fn ($w) => $w->withHeaders(['Authorization' => 'MediaBrowser Token="'.$this->is('key').'"'])->send($how, $this->at()."/$do", $with === null ? [] : ['json' => $with]));
        if (! $said->successful()) {
            throw $this->no($said, $said->status() === 401 ? 'the key is wrong' : null);
        }

        if ($how === 'GET' && ! is_array($said->json())) {
            throw $this->no($said, 'this is not Jellyfin');
        }

        return $said->json();
    }

    public function hello(): string
    {
        return 'Jellyfin '.($this->ask('GET', 'System/Info')['Version'] ?? '');
    }

    public function keys(): array
    {
        return ['library'];
    }

    public function choices(): array
    {
        $all = ['' => 'Everything'];
        foreach ($this->ask('GET', 'Library/MediaFolders')['Items'] ?? [] as $one) {
            $all[(string) $one['Id']] = 'Only '.$one['Name'];
        }

        return ['library' => ['What they see', $all, '', false]];
    }

    private function who(Account $one): ?array
    {
        if ($id = $one->memo('id')) {
            try {
                return $this->ask('GET', 'Users/'.rawurlencode($id));
            } catch (Refused $e) {
                if ($e->getCode() === 404) {
                    return null;
                }
                throw $e;
            }
        }
        foreach ((array) $this->ask('GET', 'Users') as $is) {
            if (($is['Name'] ?? null) === $one->login) {
                return $is;
            }
        }

        return null;
    }

    private function must(Account $one): array
    {
        return $this->who($one) ?? throw new Refused("$one->login is not there any longer.");
    }

    public function there(Account $one): bool
    {
        return $this->who($one) !== null;
    }

    public function make(Account $one): void
    {
        $is = $this->ask('POST', 'Users/New', ['Name' => $one->login, 'Password' => $one->word]);
        $one->note(['id' => $is['Id'] ?? null]);
    }

    /** The rules are read, changed and sent back whole, or the others would be lost. */
    private function rule(Account $one, array $new): void
    {
        $is = $this->must($one);
        $one->memo('id') || $one->note(['id' => $is['Id']]);
        $this->ask('POST', 'Users/'.rawurlencode($is['Id']).'/Policy', $new + (array) ($is['Policy'] ?? []));
    }

    public function shape(Account $one): void
    {
        $only = (string) $one->want('library', '');
        $may = (bool) $one->want('converts', true);
        $this->rule($one, ['IsAdministrator' => false, 'IsHidden' => true, 'MaxActiveSessions' => max(0, (int) $one->want('screens', 2)), 'EnableContentDownloading' => (bool) $one->want('saves', false), 'EnableContentDeletion' => false, 'EnableVideoPlaybackTranscoding' => $may, 'EnableAudioPlaybackTranscoding' => $may, 'EnableAllFolders' => $only === '', 'EnabledFolders' => $only === '' ? [] : [$only]]);
    }

    public function hold(Account $one): void
    {
        $this->rule($one, ['IsDisabled' => true]);
    }

    public function free(Account $one): void
    {
        $this->rule($one, ['IsDisabled' => false]);
    }

    public function wipe(Account $one): bool
    {
        ($is = $this->who($one)) && $this->ask('DELETE', 'Users/'.rawurlencode($is['Id']));

        return true;
    }

    public function look(Account $one): array
    {
        $is = $this->must($one);
        $now = count(array_filter((array) $this->ask('GET', 'Sessions?activeWithinSeconds=300'), fn (mixed $s): bool => is_array($s) && ($s['UserId'] ?? null) === $is['Id'] && ! empty($s['NowPlayingItem'])));

        return ['meters' => [['screens', $now, (int) $one->want('screens', 2) ?: null, 'count']], 'on' => ! ($is['Policy']['IsDisabled'] ?? false)];
    }

    public function word(Account $one, string $new): void
    {
        $this->ask('POST', 'Users/Password?userId='.rawurlencode($this->must($one)['Id']), ['NewPw' => $new]);
    }
}
