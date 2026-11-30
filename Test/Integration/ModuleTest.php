<?php
declare(strict_types=1);

namespace Yireo\GoogleTagManager2HyvaCheckout\Test\Integration;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\Module\ModuleList;
use PHPUnit\Framework\TestCase;
use Yireo\IntegrationTestHelper\Test\Integration\Traits\AssertModuleIsEnabled;
use Yireo\IntegrationTestHelper\Test\Integration\Traits\AssertModuleIsRegistered;
use Yireo\IntegrationTestHelper\Test\Integration\Traits\AssertModuleIsRegisteredForReal;

class ModuleTest extends TestCase
{
    use AssertModuleIsEnabled;
    use AssertModuleIsRegistered;
    use AssertModuleIsRegisteredForReal;

    private const MODULE_NAME = 'Yireo_GoogleTagManager2HyvaCheckout';

    public function testIfModuleIsEnabled(): void
    {
        $this->assertModuleIsEnabled(self::MODULE_NAME);
        $this->assertModuleIsRegistered(self::MODULE_NAME);
        $this->assertModuleIsRegisteredForReal(self::MODULE_NAME);
    }

    public function testModuleIsLoadedAfterItsDependencies(): void
    {
        $moduleList = ObjectManager::getInstance()->get(ModuleList::class);
        $this->assertInstanceOf(ModuleList::class, $moduleList);
        $moduleNames = $moduleList->getNames();
        $modulePosition = array_search(self::MODULE_NAME, $moduleNames, true);
        $this->assertIsInt($modulePosition);

        foreach (['Magento_Checkout', 'Magewirephp_Magewire', 'Yireo_GoogleTagManager2'] as $dependency) {
            $dependencyPosition = array_search($dependency, $moduleNames, true);
            $this->assertIsInt($dependencyPosition, $dependency . ' is enabled');
            $this->assertLessThan($modulePosition, $dependencyPosition, $dependency . ' is loaded first');
        }
    }
}
