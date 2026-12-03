<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductUnitConversion;
use App\Models\TonProfile;
use App\Models\Unit;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        $categories = $this->seedCategories();
        $units = $this->seedUnits();
        $tonProfiles = $this->seedTonProfiles();

        $productIds = $this->seedBaseProducts($categories, $units);
        $this->seedTonCutVariants($categories, $units, $tonProfiles, $productIds);
    }

    /**
     * @return array<string, int> category name => id
     */
    private function seedCategories(): array
    {
        $names = ['Tôn Hoa Sen', 'Tôn Hòa Phát', 'Tôn Đông Á', 'Sắt hộp Nam Hưng'];

        $ids = [];
        foreach ($names as $name) {
            $ids[$name] = Category::query()->firstOrCreate(
                ['name' => $name],
                ['status' => 'active']
            )->id;
        }

        return $ids;
    }

    /**
     * @return array<string, int> unit name => id
     */
    private function seedUnits(): array
    {
        $units = [
            'Mét' => 'm',
            'Kilogram' => 'kg',
            'Cây' => 'cây',
        ];

        $ids = [];
        foreach ($units as $name => $symbol) {
            $ids[$name] = Unit::query()->firstOrCreate(
                ['name' => $name],
                ['symbol' => $symbol, 'status' => 'active']
            )->id;
        }

        return $ids;
    }

    /**
     * @return array<string, int> ton profile name => id
     */
    private function seedTonProfiles(): array
    {
        $names = ['11 sóng', '9 sóng', 'Sóng ngói'];

        $ids = [];
        foreach ($names as $name) {
            $ids[$name] = TonProfile::query()->firstOrCreate(['name' => $name])->id;
        }

        return $ids;
    }

    /**
     * Sản phẩm tôn/sắt hộp gốc (product_type = ton/sat tương ứng), là hàng mua vào thực tế — theo
     * đúng rule hệ thống: product_type = 'ton'/'sat' áp dụng cho CẢ cuộn/thanh gốc lẫn biến thể đã
     * cắt/đã gia công, không chỉ biến thể. Trước đây seeder gán nhầm 'standard' cho nhóm gốc này,
     * khiến toàn bộ nghiệp vụ đặc thù (chia cuộn khi nhận hàng, chọn làm nguồn Gia công tôn, chọn
     * cuộn khi bán hàng...) bị vô hiệu hóa ngầm cho đúng 11 sản phẩm demo này.
     * Tôn: unit cơ bản = kg (mua theo kg), sale_unit = m (bán theo mét dài, khổ 1.2m).
     * Sắt hộp: unit cơ bản = kg (mua theo kg), sale_unit = cây (thanh dài 6m).
     *
     * @return array<string, int> sku => product id
     */
    private function seedBaseProducts(array $categories, array $units): array
    {
        $products = [
            [
                'sku' => 'THS-030-1200',
                'name' => 'Tôn Hoa Sen 0.3mm khổ 1200mm',
                'category' => 'Tôn Hoa Sen',
                'product_type' => 'ton',
                'specification' => 'Tôn lạnh màu, dày 0.3mm, khổ 1200mm',
                'thickness' => 0.300,
                'width' => 1.200,
                'weight' => 2.830,
                'purchase_price' => 16800,
                'selling_price' => 18500,
                'conversion_factor' => 1 / 2.830,
            ],
            [
                'sku' => 'THS-040-1200',
                'name' => 'Tôn Hoa Sen 0.4mm khổ 1200mm',
                'category' => 'Tôn Hoa Sen',
                'product_type' => 'ton',
                'specification' => 'Tôn lạnh màu, dày 0.4mm, khổ 1200mm',
                'thickness' => 0.400,
                'width' => 1.200,
                'weight' => 3.770,
                'purchase_price' => 17800,
                'selling_price' => 19600,
                'conversion_factor' => 1 / 3.770,
            ],
            [
                'sku' => 'THS-045-1200',
                'name' => 'Tôn Hoa Sen 0.45mm khổ 1200mm',
                'category' => 'Tôn Hoa Sen',
                'product_type' => 'ton',
                'specification' => 'Tôn lạnh màu, dày 0.45mm, khổ 1200mm',
                'thickness' => 0.450,
                'width' => 1.200,
                'weight' => 4.240,
                'purchase_price' => 18500,
                'selling_price' => 20400,
                'conversion_factor' => 1 / 4.240,
            ],
            [
                'sku' => 'THP-030-1200',
                'name' => 'Tôn Hòa Phát 0.3mm khổ 1200mm',
                'category' => 'Tôn Hòa Phát',
                'product_type' => 'ton',
                'specification' => 'Tôn lạnh màu, dày 0.3mm, khổ 1200mm',
                'thickness' => 0.300,
                'width' => 1.200,
                'weight' => 2.830,
                'purchase_price' => 16600,
                'selling_price' => 18300,
                'conversion_factor' => 1 / 2.830,
            ],
            [
                'sku' => 'THP-035-1200',
                'name' => 'Tôn Hòa Phát 0.35mm khổ 1200mm',
                'category' => 'Tôn Hòa Phát',
                'product_type' => 'ton',
                'specification' => 'Tôn lạnh màu, dày 0.35mm, khổ 1200mm',
                'thickness' => 0.350,
                'width' => 1.200,
                'weight' => 3.300,
                'purchase_price' => 17300,
                'selling_price' => 19000,
                'conversion_factor' => 1 / 3.300,
            ],
            [
                'sku' => 'TDA-030-1200',
                'name' => 'Tôn Đông Á 0.3mm khổ 1200mm',
                'category' => 'Tôn Đông Á',
                'product_type' => 'ton',
                'specification' => 'Tôn lạnh màu, dày 0.3mm, khổ 1200mm',
                'thickness' => 0.300,
                'width' => 1.200,
                'weight' => 2.830,
                'purchase_price' => 16900,
                'selling_price' => 18700,
                'conversion_factor' => 1 / 2.830,
            ],
            [
                'sku' => 'TDA-040-1200',
                'name' => 'Tôn Đông Á 0.4mm khổ 1200mm',
                'category' => 'Tôn Đông Á',
                'product_type' => 'ton',
                'specification' => 'Tôn lạnh màu, dày 0.4mm, khổ 1200mm',
                'thickness' => 0.400,
                'width' => 1.200,
                'weight' => 3.770,
                'purchase_price' => 17900,
                'selling_price' => 19700,
                'conversion_factor' => 1 / 3.770,
            ],
            [
                'sku' => 'SH-2020-12',
                'name' => 'Sắt hộp Nam Hưng 20x20mm dày 1.2mm',
                'category' => 'Sắt hộp Nam Hưng',
                'product_type' => 'sat',
                'specification' => 'Sắt hộp vuông 20x20mm, dày 1.2mm, cây dài 6m',
                'width' => 0.020,
                'thickness' => 0.0012,
                'length' => 6.000,
                'weight' => 5.000,
                'purchase_price' => 16500,
                'selling_price' => 18200,
                'sale_unit' => 'Cây',
            ],
            [
                'sku' => 'SH-3030-14',
                'name' => 'Sắt hộp Nam Hưng 30x30mm dày 1.4mm',
                'category' => 'Sắt hộp Nam Hưng',
                'product_type' => 'sat',
                'specification' => 'Sắt hộp vuông 30x30mm, dày 1.4mm, cây dài 6m',
                'width' => 0.030,
                'thickness' => 0.0014,
                'length' => 6.000,
                'weight' => 9.700,
                'purchase_price' => 16700,
                'selling_price' => 18400,
                'sale_unit' => 'Cây',
            ],
            [
                'sku' => 'SH-4040-18',
                'name' => 'Sắt hộp Nam Hưng 40x40mm dày 1.8mm',
                'category' => 'Sắt hộp Nam Hưng',
                'product_type' => 'sat',
                'specification' => 'Sắt hộp vuông 40x40mm, dày 1.8mm, cây dài 6m',
                'width' => 0.040,
                'thickness' => 0.0018,
                'length' => 6.000,
                'weight' => 16.800,
                'purchase_price' => 16900,
                'selling_price' => 18600,
                'sale_unit' => 'Cây',
            ],
            [
                'sku' => 'SH-5050-20',
                'name' => 'Sắt hộp Nam Hưng 50x50mm dày 2.0mm',
                'category' => 'Sắt hộp Nam Hưng',
                'product_type' => 'sat',
                'specification' => 'Sắt hộp vuông 50x50mm, dày 2.0mm, cây dài 6m',
                'width' => 0.050,
                'thickness' => 0.0020,
                'length' => 6.000,
                'weight' => 23.300,
                'purchase_price' => 17100,
                'selling_price' => 18900,
                'sale_unit' => 'Cây',
            ],
        ];

        $ids = [];
        foreach ($products as $data) {
            $saleUnit = $data['sale_unit'] ?? 'Mét';

            $product = Product::query()->firstOrCreate(
                ['sku' => $data['sku']],
                [
                    'name' => $data['name'],
                    'category_id' => $categories[$data['category']],
                    'unit_id' => $units['Kilogram'],
                    'purchase_unit_id' => $units['Kilogram'],
                    'sale_unit_id' => $units[$saleUnit],
                    'product_type' => $data['product_type'],
                    'specification' => $data['specification'],
                    'length' => $data['length'] ?? null,
                    'width' => $data['width'] ?? null,
                    'thickness' => $data['thickness'] ?? null,
                    'weight' => $data['weight'] ?? null,
                    'purchase_price' => $data['purchase_price'],
                    'selling_price' => $data['selling_price'],
                    'status' => 'active',
                ]
            );

            $ids[$data['sku']] = $product->id;

            // Chỉ các sản phẩm tôn bán theo mét mới cần quy đổi kg -> m (mua theo kg, bán theo m).
            if (isset($data['conversion_factor'])) {
                ProductUnitConversion::query()->firstOrCreate(
                    [
                        'product_id' => $product->id,
                        'from_unit_id' => $units['Kilogram'],
                        'to_unit_id' => $units['Mét'],
                    ],
                    [
                        'factor' => round($data['conversion_factor'], 6),
                        'note' => 'Quy đổi theo khối lượng danh định/mét dài',
                    ]
                );
            }
        }

        return $ids;
    }

    /**
     * Sản phẩm tôn đã cắt theo chiều dài + loại sóng (product_type = ton), sinh ra từ nghiệp vụ
     * Gia công tôn. Mỗi biến thể gắn với đúng (Product nguồn, length, ton_profile_id) — xem
     * tasks_addition/phase07/task_26.md.
     */
    private function seedTonCutVariants(array $categories, array $units, array $tonProfiles, array $productIds): void
    {
        $variants = [
            [
                'sku' => 'THS-030-1200-11S-3M',
                'name' => 'Tôn Hoa Sen 0.3mm khổ 1200mm - 11 sóng - dài 3m',
                'category' => 'Tôn Hoa Sen',
                'based_on' => 'THS-030-1200',
                'ton_profile' => '11 sóng',
                'length' => 3.000,
                'purchase_price' => 47500,
                'selling_price' => 52500,
            ],
            [
                'sku' => 'THS-030-1200-11S-4M',
                'name' => 'Tôn Hoa Sen 0.3mm khổ 1200mm - 11 sóng - dài 4m',
                'category' => 'Tôn Hoa Sen',
                'based_on' => 'THS-030-1200',
                'ton_profile' => '11 sóng',
                'length' => 4.000,
                'purchase_price' => 63300,
                'selling_price' => 70000,
            ],
            [
                'sku' => 'THS-030-1200-9S-3M',
                'name' => 'Tôn Hoa Sen 0.3mm khổ 1200mm - 9 sóng - dài 3m',
                'category' => 'Tôn Hoa Sen',
                'based_on' => 'THS-030-1200',
                'ton_profile' => '9 sóng',
                'length' => 3.000,
                'purchase_price' => 47500,
                'selling_price' => 52500,
            ],
            [
                'sku' => 'THS-040-1200-11S-4M',
                'name' => 'Tôn Hoa Sen 0.4mm khổ 1200mm - 11 sóng - dài 4m',
                'category' => 'Tôn Hoa Sen',
                'based_on' => 'THS-040-1200',
                'ton_profile' => '11 sóng',
                'length' => 4.000,
                'purchase_price' => 67100,
                'selling_price' => 74400,
            ],
            [
                'sku' => 'THP-030-1200-SN-3M',
                'name' => 'Tôn Hòa Phát 0.3mm khổ 1200mm - Sóng ngói - dài 3m',
                'category' => 'Tôn Hòa Phát',
                'based_on' => 'THP-030-1200',
                'ton_profile' => 'Sóng ngói',
                'length' => 3.000,
                'purchase_price' => 47000,
                'selling_price' => 52000,
            ],
            [
                'sku' => 'TDA-030-1200-11S-3M',
                'name' => 'Tôn Đông Á 0.3mm khổ 1200mm - 11 sóng - dài 3m',
                'category' => 'Tôn Đông Á',
                'based_on' => 'TDA-030-1200',
                'ton_profile' => '11 sóng',
                'length' => 3.000,
                'purchase_price' => 47800,
                'selling_price' => 52900,
            ],
        ];

        foreach ($variants as $data) {
            Product::query()->firstOrCreate(
                ['sku' => $data['sku']],
                [
                    'name' => $data['name'],
                    'category_id' => $categories[$data['category']],
                    'unit_id' => $units['Mét'],
                    'purchase_unit_id' => $units['Mét'],
                    'sale_unit_id' => $units['Mét'],
                    'product_type' => 'ton',
                    'ton_profile_id' => $tonProfiles[$data['ton_profile']],
                    'based_on_product_id' => $productIds[$data['based_on']],
                    'width' => 1.200,
                    'length' => $data['length'],
                    'purchase_price' => $data['purchase_price'],
                    'selling_price' => $data['selling_price'],
                    'status' => 'active',
                ]
            );
        }
    }
}
