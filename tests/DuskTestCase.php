<?php

namespace Tests;

use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Facebook\WebDriver\Remote\RemoteWebElement;
use Facebook\WebDriver\WebDriverBy;
use Illuminate\Foundation\Application;
use Laravel\Dusk\Browser;
use Laravel\Dusk\TestCase as BrowserTestCase;
use PHPUnit\Framework\Assert;
use Symfony\Component\Process\Process;

abstract class DuskTestCase extends BrowserTestCase
{
    private array $uploadFiles = [];

    public function createApplication(): Application
    {
        return require __DIR__.'/Support/Browser/bootstrap.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        $directory = getenv('PAWPAW_REPORT_DIR');
        if (! $directory) {
            throw new \RuntimeException('Run browser tests through tests/Reporting/run.mjs to keep unique evidence.');
        }
        $artifacts = $directory.'/e2e/artifacts';
        if (! is_dir($artifacts)) {
            mkdir($artifacts, 0777, true);
        }
        Browser::$baseUrl = 'http://localhost:8765';
        Browser::$waitSeconds = 30;
        Browser::$storeScreenshotsAt = $artifacts;
        Browser::$storeConsoleLogAt = $artifacts;
        Browser::$storeSourceAt = $artifacts;
        Browser::macro('visitReady', function (string $url): Browser {
            /** @var Browser $this */
            return $this->visit($url)->waitUntil('document.readyState !== "loading" && (() => {const roots=[...document.querySelectorAll("[wire\\\\:id]")];return roots.length === 0 || Boolean(window.Livewire && window.Alpine) && roots.every(element => Boolean(element.__livewire));})()');
        });
        Browser::macro('assertElementsCount', function (string $selector, int $count): Browser {
            /** @var Browser $browser */
            $browser = $this;
            $browser->waitUsing(10, 100, fn (): bool => count($browser->elements($selector)) === $count);
            Assert::assertCount($count, $browser->elements($selector));

            return $browser;
        });
    }

    protected function driver(): RemoteWebDriver
    {
        $options = (new ChromeOptions)->addArguments([
            '--headless=new', '--disable-gpu', '--no-sandbox', '--window-size=1440,1000',
            '--no-proxy-server', '--host-resolver-rules=MAP *.localhost 127.0.0.1, MAP localhost 127.0.0.1',
        ]);
        $binary = getenv('PAWPAW_CHROME_BINARY');
        if ($binary) {
            $options->setBinary($binary);
        }
        $capabilities = DesiredCapabilities::chrome();
        $capabilities->setCapability(ChromeOptions::CAPABILITY, $options);
        $capabilities->setCapability('pageLoadStrategy', 'eager');
        $driver = RemoteWebDriver::create(getenv('DUSK_DRIVER_URL') ?: 'http://127.0.0.1:9515', $capabilities);
        $driver->manage()->timeouts()->setScriptTimeout(120);
        (new ChromeDevToolsDriver($driver))->execute('Network.setBlockedURLs', ['urls' => ['https://fluxui.dev/img/demo/user.png']]);
        $downloads = getenv('PAWPAW_REPORT_DIR').'/e2e/downloads';
        if (! is_dir($downloads)) {
            mkdir($downloads, 0777, true);
        }
        (new ChromeDevToolsDriver($driver))->execute('Page.setDownloadBehavior', ['behavior' => 'allow', 'downloadPath' => realpath($downloads)]);

        return $driver;
    }

    protected function tearDown(): void
    {
        try {
            static::closeAll();
        } finally {
            foreach ($this->uploadFiles as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            parent::tearDown();
        }
    }

    /** @return array<string, mixed>|null */
    protected function fixture(string $mode, string ...$arguments): ?array
    {
        $process = new Process([PHP_BINARY, base_path('tests/Support/Browser/fixture.php'), $mode, ...$arguments], base_path());
        $process->mustRun();

        try {
            return json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new \RuntimeException('Fixture '.$mode.' returned invalid JSON: '.$process->getOutput().$process->getErrorOutput(), 0, $exception);
        }
    }

    protected function loginClient(Browser $browser, array $account, string $destination = '/client-dashboard'): void
    {
        $browser->visitReady('/client-login')->type('#client-login-identifier', $account['email'])
            ->type('#client-login-password', $account['password'])->press('Masuk Sekarang')->waitForLocation($destination);
    }

    protected function loginOwner(Browser $browser, array $data, bool $frontOffice = false, string $destination = '/admin'): void
    {
        $account = $frontOffice ? $data['frontOffice'] : ($data['owner'] ?? $data);
        $browser->visitReady($data['base'].'/login');
        $this->typeLabel($browser, 'Email, username, atau nomor HP', $account['email']);
        $this->typeLabel($browser, 'Password', $account['password']);
        $browser->press('Masuk')->waitUntil('window.location.pathname === '.json_encode($destination), 30);
    }

    protected function openClientBooking(Browser $browser, array $data, ?string $category = null): void
    {
        $this->loginClient($browser, $data['client']);
        $browser->visitReady('/clinic/booking/'.$data['slug']);
        if ($category !== null) {
            $browser->press($category === 'Clinic' ? 'Klinik / Medis' : $category)->waitFor('[role="radio"]');
            $selector = '[role="radio"][wire\\:click="selectItem('.$data['services'][$category]['itemId'].')"]';
            $browser->waitFor($selector)->click($selector);
        }
    }

    protected function loginAdmin(Browser $browser, array $account, bool $remember = false): void
    {
        $browser->visitReady('/super-admin/login');
        $this->typeLabel($browser, 'Email', $account['email']);
        $this->typeLabel($browser, 'Password', $account['password']);
        if ($remember) {
            $browser->waitFor('[role="checkbox"]')->click('[role="checkbox"]')->assertAttribute('[role="checkbox"]', 'aria-checked', 'true');
        }
        $browser->press('Masuk')->waitForLocation('/super-admin/dashboard');
    }

    protected function fieldSelector(Browser $browser, string $label): string
    {
        $selector = '';
        $browser->waitUsing(10, 100, function () use ($browser, $label, &$selector): bool {
            $found = $browser->driver->executeScript('const label = [...document.querySelectorAll("label, [data-flux-label]")].find(el => el.getClientRects().length && el.textContent.trim().startsWith(arguments[0])); const id = label?.getAttribute("for"); if(id) return "[id="+JSON.stringify(id)+"]"; if(label?.id && document.querySelector("[aria-labelledby~="+JSON.stringify(label.id)+"]")) return "[aria-labelledby~="+JSON.stringify(label.id)+"]"; return null;', [$label]);
            if (is_string($found) && $found !== '') {
                $selector = $found;

                return true;
            }

            return false;
        }, 'Cannot find a rendered input labelled '.$label);

        return $selector;
    }

    protected function typeLabel(Browser $browser, string $label, string $value): void
    {
        $browser->type($this->fieldSelector($browser, $label), $value);
    }

    protected function pressReady(Browser $browser, string $text): Browser
    {
        $browser->waitUsing(10, 100, function () use ($browser, $text): bool {
            $buttons = $browser->driver->findElements(WebDriverBy::xpath('//button[contains(normalize-space(.),'.json_encode($text).')]'));
            foreach ($buttons as $button) {
                if (! $button->isDisplayed() || ! $button->isEnabled()) {
                    continue;
                }
                $ready = $browser->driver->executeScript('const button=arguments[0];button.scrollIntoView({block:"center",behavior:"instant"});const r=button.getBoundingClientRect();return button.contains(document.elementFromPoint(r.left+r.width/2,r.top+r.height/2));', [$button]);
                if ($ready) {
                    $button->click();

                    return true;
                }
            }

            return false;
        }, 'No enabled, unobscured button containing '.$text);

        return $browser;
    }

    protected function selectBookingDate(Browser $browser, string $model, string $label, string $isoDate): void
    {
        $date = new \DateTimeImmutable($isoDate);
        $dialog = '[role="dialog"][aria-label='.json_encode($label).']';
        $display = '#booking-'.$model.'-display';
        $browser->waitFor($display)->waitUsing(10, 100, fn () => $browser->element($display)->isEnabled())->click($display)->waitFor($dialog);
        $browser->select($dialog.' select[aria-label="Pilih tahun"]', $date->format('Y'))
            ->select($dialog.' .flatpickr-monthDropdown-months', (string) ((int) $date->format('m') - 1));
        $day = $browser->driver->findElement(WebDriverBy::xpath('//*[@role="dialog" and @aria-label='.json_encode($label).']//*[contains(@class,"flatpickr-day") and not(contains(@class,"prevMonthDay")) and not(contains(@class,"nextMonthDay")) and normalize-space(.)='.json_encode($date->format('j')).']'));
        $day->click();
        $browser->waitUntil('document.querySelector('.json_encode('[data-booking-date-picker][data-model="'.$model.'"]').').dataset.value === '.json_encode($isoDate));
        $browser->assertInputValue('#booking-'.$model, $isoDate);
    }

    protected function setNativeValue(Browser $browser, string $selector, string $value): void
    {
        $browser->driver->executeScript('const input=document.querySelector(arguments[0]);input.value=arguments[1];input.dispatchEvent(new Event("input",{bubbles:true}));input.dispatchEvent(new Event("change",{bubbles:true}));', [$selector, $value]);
    }

    protected function applyDashboardRange(Browser $browser, string $prefix, string $start, string $end): void
    {
        $button = 'button[aria-haspopup="dialog"]';
        $browser->waitUntil('Boolean(document.querySelector('.json_encode($button).')?.parentElement._x_dataStack)');
        if (! $browser->element('#'.$prefix.'-start-date')->isDisplayed()) {
            $browser->click($button)->waitFor('#'.$prefix.'-start-date');
        }
        $this->setNativeValue($browser, '#'.$prefix.'-start-date', $start);
        $this->setNativeValue($browser, '#'.$prefix.'-end-date', $end);
        $browser->press('Terapkan Tanggal');
    }

    protected function uploadFile(string $extension = 'png', int $padding = 0): string
    {
        $path = sys_get_temp_dir().'/pawpaw-dusk-'.bin2hex(random_bytes(8)).'.'.$extension;
        $contents = $extension === 'pdf' ? "%PDF-1.4\n%%EOF" : base64_decode($this->fixture('test-image')['base64'], true);
        file_put_contents($path, $contents.str_repeat(' ', $padding));
        $this->uploadFiles[] = $path;

        return $path;
    }

    protected function clickRowAction(Browser $browser, string $text, string $action): void
    {
        $row = $this->row($browser, $text);
        $row->findElement(WebDriverBy::xpath('.//button[@aria-label='.json_encode($action).' or normalize-space(.)='.json_encode($action).']'))->click();
    }

    protected function row(Browser $browser, string $text): RemoteWebElement
    {
        $this->assertRows($browser, $text, 1);

        return $browser->driver->findElement(WebDriverBy::xpath('//tbody/tr[contains(.,'.json_encode($text).')]'));
    }

    protected function assertRows(Browser $browser, string $text, int $count): void
    {
        $xpath = WebDriverBy::xpath('//tbody/tr[contains(.,'.json_encode($text).')]');
        $browser->waitUsing(10, 100, fn () => count($browser->driver->findElements($xpath)) === $count,
            'Expected '.$count.' table rows containing '.$text);
        Assert::assertCount($count, $browser->driver->findElements($xpath));
    }

    protected function observeRequests(Browser $browser): void
    {
        $browser->script(<<<'JS'
window.__pawpawResponses = [];
if (!window.__pawpawObserving) {
 const original = window.fetch;
 window.fetch = async (...args) => { const response = await original(...args); window.__pawpawResponses.push({body: String(args[1]?.body || ''), status: response.status}); return response; };
 window.__pawpawObserving = true;
}
JS);
    }

    protected function responseStatus(Browser $browser, string $method): int
    {
        $browser->waitUntil('window.__pawpawResponses?.some(r => r.body.includes('.json_encode($method).'))');

        return $browser->driver->executeScript('return window.__pawpawResponses.findLast(r => r.body.includes(arguments[0])).status;', [$method]);
    }

    protected function captureFailuresFor($browsers): void
    {
        parent::captureFailuresFor($browsers);
        foreach ($browsers as $key => $browser) {
            $browser->storeSource('failure-'.$this->getCallerName().'-'.$key);
        }
    }

    /** Call a real browser-side Livewire action, including cases blocked by client validation. */
    protected function callLivewire(Browser $browser, string $component, string $method, array $parameters = []): array
    {
        $browser->waitUntil('Boolean(window.Livewire)');

        $browser->driver->executeScript(<<<'JS'
const [name, method, params] = arguments;
window.__pawpawActionResult = null;
document.activeElement?.blur();
const root = [...document.querySelectorAll('[wire\\:id]')].find(el => JSON.parse(el.getAttribute('wire:snapshot')).memo.name === name);
if (!root) { window.__pawpawActionResult = {error: 'Component missing: '+name}; return; }
const original = window.fetch;
let status = null;
let finished = false;
const finish = value => { if(!finished) { finished=true;window.fetch=original;window.__pawpawActionResult=value; } };
window.fetch = async (...args) => { const response = await original(...args); status = response.status; if(status>=400) finish({status,error:'HTTP '+status}); return response; };
Promise.resolve(window.Livewire.find(root.getAttribute('wire:id')).call(method, ...params))
 .then(() => finish({status}), error => finish({status, error: String(error)}));
JS, [$component, $method, $parameters]);
        $browser->waitUntil('window.__pawpawActionResult !== null', 15);

        // WebDriver treats an object containing "error" as a protocol error, even when it is application data.
        return json_decode($browser->driver->executeScript('return JSON.stringify(window.__pawpawActionResult);'), true, 512, JSON_THROW_ON_ERROR);
    }

    /** Read a public property from a mounted Livewire component on the current page. */
    protected function livewireGet(Browser $browser, string $component, string $property): mixed
    {
        return $browser->driver->executeScript(
            'const root=[...document.querySelectorAll("["+CSS.escape("wire:id")+"]")].find(el=>JSON.parse(el.getAttribute("wire:snapshot")).memo.name===arguments[0]);return root?window.Livewire.find(root.getAttribute("wire:id")).get(arguments[1]):null;',
            [$component, $property],
        );
    }

    /** Mutate a client-side Livewire property without triggering a separate network request (for tampered-input tests). */
    protected function livewireSetLocal(Browser $browser, string $component, string $property, mixed $value): void
    {
        $browser->driver->executeScript(
            'const root=[...document.querySelectorAll("["+CSS.escape("wire:id")+"]")].find(el=>JSON.parse(el.getAttribute("wire:snapshot")).memo.name===arguments[0]);window.Livewire.find(root.getAttribute("wire:id")).$set(arguments[1],arguments[2],false);',
            [$component, $property, $value],
        );
    }
}
