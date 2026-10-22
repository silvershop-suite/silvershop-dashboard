<?php

use SilverStripe\CMS\Model\SiteTree;

/**
 * Minimal `Page` stub for the isolated test clean-room. silvershop/core ships Page subclasses
 * (e.g. AccountPage extends Page) that expect the app-provided `Page` class, which doesn't exist when
 * the module is tested on its own — so the kernel can't boot without this. It lives in the test-only
 * directory (not scanned at runtime), mirroring the suite's other modules.
 */
class Page extends SiteTree
{
}
