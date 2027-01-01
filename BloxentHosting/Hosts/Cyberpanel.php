<?php

namespace Paymenter\Extensions\Servers\BloxentHosting\Hosts;

use Paymenter\Extensions\Servers\BloxentHosting\Host;
use Paymenter\Extensions\Servers\BloxentHosting\Models\Account;
use Paymenter\Extensions\Servers\BloxentHosting\Refused;

/** CyberPanel, over its API. */
class Cyberpanel extends Host
{
    public const string NAME = 'CyberPanel';

    public const string HELP = 'In CyberPanel under Users, API Access: allow the API for the user whose name you enter here. A user with two-factor sign-in does not work.';

    public const string AT = 'https://host.example.com:8090';

    public const array FIELDS = ['user' => ['User', 'text', 'One who may make websites.'], 'key' => ['Password', 'password', 'Of this user.']];

    public const array SELLS = ['php' => ['PHP version', 'For new websites, for example 8.3.', '8.3']];

    public const bool DOMAIN = true;

    public const array CAN = ['word'];

    private function ask(string $do, array $with, string $good): array
    {
        $said = $this->send(fn ($w) => $w->timeout(240)->post($this->at()."/api/$do", ['adminUser' => $this->is('user'), 'adminPass' => $this->is('key')] + $with));
        $is = $said->json();
        if (! is_array($is) || (int) ($is[$good] ?? 0) !== 1) {
            throw $this->no($said, is_array($is) ? self::short((string) ($is['error_message'] ?? '')) : null);
        }

        return $is;
    }

    public function hello(): string
    {
        $this->ask('verifyConn', [], 'verifyConn');

        return 'CyberPanel';
    }

    public function keys(): array
    {
        return ['plan'];
    }

    public function choices(): array
    {
        $said = $this->send(fn ($w) => $w->post($this->at().'/api/listPackage', ['adminUser' => $this->is('user'), 'adminPass' => $this->is('key')]));
        $all = $said->json();
        if (! is_array($all) || ! array_is_list($all)) {
            throw $this->no($said, self::short((string) $said->json('error_message')));
        }

        return ['plan' => ['Package', array_combine($all, $all), 'As you made it in CyberPanel under Packages.']];
    }

    public function there(Account $one): bool
    {
        // It cannot be asked for a website, only for the user, and that one is made first.
        $said = $this->send(fn ($w) => $w->post($this->at().'/api/getUserInfo', ['adminUser' => $this->is('user'), 'adminPass' => $this->is('key'), 'username' => $one->login]));
        if ((int) $said->json('status') === 1) {
            return true;
        }
        if (preg_match('/does not exist/i', (string) $said->json('error_message'))) {
            return false;
        }
        throw $this->no($said, self::short((string) $said->json('error_message')));
    }

    public function make(Account $one): void
    {
        $this->site($one);
        $one->note(['site' => true]);
    }

    private function site(Account $one): void
    {
        try {
            $this->ask('createWebsite', ['domainName' => $one->domain, 'ownerEmail' => $one->service->user->email, 'packageName' => $one->want('plan', 'Default'), 'websiteOwner' => $one->login, 'ownerPassword' => $one->word, 'websitesLimit' => 1, 'acl' => 'user', 'phpSelection' => 'PHP '.$one->want('php', '8.3')], 'createWebSiteStatus');
        } catch (Refused $e) {
            // Our user is there from a try before, and so is the website.
            if (! ($one->memo('sent') && preg_match('/already exists/i', $e->getMessage()) && $this->there($one))) {
                throw $e;
            }
        }
    }

    public function shape(Account $one): void
    {
        if (! $one->memo('site')) {
            // The user was made, but the answer about the website got lost.
            $this->site($one);
            $one->note(['site' => true]);
        }
        if ($one->want('plan') && $one->memo('plan', $one->want('plan')) !== $one->want('plan')) {
            $this->ask('changePackageAPI', ['websiteName' => $one->domain, 'packageName' => $one->want('plan')], 'changePackage');
        }
        $one->note(['plan' => $one->want('plan')]);
    }

    public function hold(Account $one): void
    {
        $this->ask('submitWebsiteStatus', ['websiteName' => $one->domain, 'state' => 'Suspend'], 'websiteStatus');
    }

    public function free(Account $one): void
    {
        $this->ask('submitWebsiteStatus', ['websiteName' => $one->domain, 'state' => 'Un-Suspend'], 'websiteStatus');
    }

    public function wipe(Account $one): bool
    {
        if (! $one->memo('wiped')) {
            try {
                $this->ask('deleteWebsite', ['domainName' => $one->domain], 'websiteDeleteStatus');
            } catch (Refused $e) {
                if (! preg_match('/does not exist/i', $e->getMessage())) {
                    throw $e;
                }
            }
            $one->note(['wiped' => true]);
        }
        if ($this->there($one)) {
            $said = $this->send(fn ($w) => $w->timeout(120)->post($this->at().'/api/submitUserDeletion', ['adminUser' => $this->is('user'), 'adminPass' => $this->is('key'), 'accountUsername' => $one->login]));
            // Its versions answer in different words. What counts is whether the user is still there.
            $this->there($one) && throw $this->no($said, self::short((string) $said->json('error_message')) ?: 'the user is still there');
        }

        return true;
    }

    public function look(Account $one): array
    {
        if (! $this->there($one)) {
            throw new Refused("$one->login is not there any longer.");
        }

        return ['facts' => array_filter(['plan' => (string) $one->want('plan')]), 'on' => ! $one->held];
    }

    public function word(Account $one, string $new): void
    {
        $this->ask('changeUserPassAPI', ['websiteOwner' => $one->login, 'ownerPassword' => $new], 'changeStatus');
    }
}
