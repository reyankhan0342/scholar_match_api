<?php

namespace Database\Seeders;

use App\Models\University;
use Illuminate\Database\Seeder;

class ChineseUniversitiesSeeder extends Seeder
{
    public function run(): void
    {
        // Only the fields given by the user are populated.
        // firstOrCreate prevents duplicates and preserves later manual edits.
        $names = [
            'Zhejiang University',
            'Tsinghua University',
            'Peking University',
            'Shanghai Jiao Tong University',
            'Fudan University',
            'University of Science and Technology of China',
            'Nanjing University',
            'Wuhan University',
            'Huazhong University of Science and Technology',
            'Xi\'an Jiaotong University',
            'Harbin Institute of Technology',
            'Beijing Institute of Technology',
            'Beihang University',
            'Tongji University',
            'Southeast University',
            'Tianjin University',
            'Nankai University',
            'Sun Yat-sen University',
            'Sichuan University',
            'Shandong University',
            'Central South University',
            'South China University of Technology',
            'University of Electronic Science and Technology of China',
            'Northwestern Polytechnical University',
            'Xidian University',
            'Beijing University of Posts and Telecommunications',
            'Dalian University of Technology',
            'Chongqing University',
            'Hunan University',
            'Jilin University',
            'Northeastern University',
            'Lanzhou University',
            'Xiamen University',
            'Shenzhen University',
            'Shanghai University',
            'Soochow University',
            'Southwest University',
            'Southwest Jiaotong University',
            'Beijing Jiaotong University',
            'Beijing University of Technology',
            'University of Science and Technology Beijing',
            'Beijing Normal University',
            'East China Normal University',
            'Central China Normal University',
            'South China Normal University',
            'Northeast Normal University',
            'Hunan Normal University',
            'Nanjing Normal University',
            'Shaanxi Normal University',
            'Jiangsu University',
            'Zhejiang University of Technology',
            'Hangzhou Dianzi University',
            'Nanjing University of Aeronautics and Astronautics',
            'Nanjing University of Science and Technology',
            'Nanjing University of Posts and Telecommunications',
            'Chongqing University of Posts and Telecommunications',
            'Xi\'an University of Posts and Telecommunications',
            'Guilin University of Electronic Technology',
            'Chengdu University of Information Technology',
            'Guangdong University of Technology',
            'Wuhan University of Technology',
            'Hefei University of Technology',
            'Harbin Engineering University',
            'China University of Mining and Technology',
            'China University of Petroleum (East China)',
            'China University of Petroleum (Beijing)',
            'China University of Geosciences (Wuhan)',
            'China University of Geosciences (Beijing)',
            'North China Electric Power University',
            'Beijing University of Chemical Technology',
            'ShanghaiTech University',
            'Southern University of Science and Technology',
            'University of Chinese Academy of Sciences',
            'Zhengzhou University',
            'Henan University',
            'Anhui University',
            'Fuzhou University',
            'Nanchang University',
            'Guangxi University',
            'Yunnan University',
            'Guizhou University',
            'Hainan University',
            'Ningxia University',
            'Xinjiang University',
            'Inner Mongolia University',
            'Qinghai University',
            'Hebei University',
            'Hebei University of Technology',
            'Shanxi University',
            'Taiyuan University of Technology',
            'Kunming University of Science and Technology',
            'Qingdao University',
            'Qingdao University of Science and Technology',
            'Ningbo University',
            'Wenzhou University',
            'Yangzhou University',
            'Chang\'an University',
            'Jinan University',
            'Jiangnan University',
            'Shandong University of Science and Technology',
        ];

        foreach ($names as $name) {
            University::firstOrCreate(
                ['name' => $name],
                ['country' => 'China', 'is_active' => true]
            );
        }

        $this->command?->info('Processed ' . count($names) . ' university names.');
    }
}
