<?php

namespace Tests\Unit;

use App\Services\OfficialFacultyProfileVerifier;
use PHPUnit\Framework\TestCase;

class OfficialFacultyProfileVerifierTest extends TestCase
{
    public function test_requires_an_official_https_url_without_an_alternate_port(): void
    {
        $v = new OfficialFacultyProfileVerifier;

        self::assertTrue($v->isOfficialHttpsUrl('https://faculty.hit.edu.cn/people/lin', 'hit.edu.cn'));
        self::assertFalse($v->isOfficialHttpsUrl('https://hit.edu.cn.evil.com/people/lin', 'hit.edu.cn'));
        self::assertFalse($v->isOfficialHttpsUrl('http://faculty.hit.edu.cn/people/lin', 'hit.edu.cn'));
        self::assertFalse($v->isOfficialHttpsUrl('https://faculty.hit.edu.cn:8443/people/lin', 'hit.edu.cn'));
    }

    public function test_accepts_name_rank_and_one_exact_research_area_in_page(): void
    {
        $v = new OfficialFacultyProfileVerifier;
        $html = '<html><body><h1>Li Ming</h1><p>Professor</p><p>Cloud Security and Intrusion Detection</p></body></html>';
        self::assertSame(['verified' => true, 'reason' => 'page_evidence_found'],
            $v->evaluateHtml($html, 'Li Ming', 'Professor', ['Cloud Security']));
    }

    public function test_rejects_missing_name_rank_and_research_evidence(): void
    {
        $v = new OfficialFacultyProfileVerifier;
        $html = '<html><body><h1>Li Ming</h1><p>Professor</p><p>Computer Vision</p></body></html>';
        self::assertSame('research_area_not_found', $v->evaluateHtml($html, 'Li Ming', 'Professor', ['Cloud Security'])['reason']);
        self::assertSame('name_not_found', $v->evaluateHtml($html, 'Wang Wei', 'Professor', ['Computer Vision'])['reason']);
        self::assertSame('rank_not_found_near_name', $v->evaluateHtml('<h1>Li Ming</h1><p>Student</p><p>Cloud Security</p>', 'Li Ming', 'Professor', ['Cloud Security'])['reason']);
    }

    public function test_recognizes_chinese_associate_professor_title(): void
    {
        $v = new OfficialFacultyProfileVerifier;
        self::assertTrue($v->evaluateHtml('<h1>李明 副教授</h1><p>网络安全</p>', '李明', 'Associate Professor', ['网络安全'])['verified']);
    }
}
