<?php
declare(strict_types=1);

namespace CodeCave\EAN\Model\Settings;

use Magento\Directory\Model\ResourceModel\Country\CollectionFactory;

class CountryList
{
    /**
     * @param CollectionFactory $collectionFactory
     */
    public function __construct(private readonly CollectionFactory $collectionFactory)
    {
    }

    /**
     * The ids that are not in Magento's country list
     *
     * @param string[] $countryIds
     * @return string[]
     */
    public function unknown(array $countryIds): array
    {
        return array_values(array_diff($countryIds, $this->collectionFactory->create()->getColumnValues('country_id')));
    }
}
