<?php

namespace App\Support;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Builds the sample data: a 2027 plan in progress and a finished 2026 plan,
 * with allocations, reports, activities, history and notifications.
 *
 * This is a line-by-line port of buildSeed() from the prototype's data.js.
 * It uses the same seeded random numbers (mulberry32), so the database gets
 * exactly the same sample data the prototype showed.
 */
class DemoData
{
    public const SEED_YEAR = 2027;

    public const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

    /**
     * Placeholder staff. Replace with the real DTI Bohol roster.
     * One line per account. Maria Santos handles three areas, so she has three. build() adds the usernames.
     *
     * @var array<int, array{id: string, name: string, area: string, email: string, division: string, role: string, active: bool}>
     */
    public const USERS = [
        ['id' => 'u0', 'name' => 'Rosario Lim', 'area' => '', 'email' => 'rosario.lim@demo.local', 'division' => 'PMSU', 'role' => 'admin', 'active' => true],
        ['id' => 'u1', 'name' => 'Juan Dela Cruz', 'area' => 'NC Tagbilaran', 'email' => 'juan.delacruz@demo.local', 'division' => 'SDD', 'role' => 'employee', 'active' => true],
        ['id' => 'u2', 'name' => 'Maria Santos', 'area' => 'NC Tubigon', 'email' => 'maria.santos@demo.local', 'division' => 'SDD', 'role' => 'employee', 'active' => true],
        ['id' => 'u11', 'name' => 'Maria Santos', 'area' => 'NC Talibon', 'email' => 'maria.santos@demo.local', 'division' => 'SDD', 'role' => 'employee', 'active' => true],
        ['id' => 'u12', 'name' => 'Maria Santos', 'area' => 'NC Ubay', 'email' => 'maria.santos@demo.local', 'division' => 'SDD', 'role' => 'employee', 'active' => true],
        ['id' => 'u3', 'name' => 'Jose Reyes', 'area' => 'NC Jagna', 'email' => 'jose.reyes@demo.local', 'division' => 'SDD', 'role' => 'employee', 'active' => true],
        ['id' => 'u4', 'name' => 'Ana Villanueva', 'area' => 'NC Carmen', 'email' => 'ana.villanueva@demo.local', 'division' => 'SDD', 'role' => 'employee', 'active' => true],
        ['id' => 'u5', 'name' => 'Carlo Mendoza', 'area' => 'Provincial Office', 'email' => 'carlo.mendoza@demo.local', 'division' => 'CPD', 'role' => 'employee', 'active' => true],
        ['id' => 'u6', 'name' => 'Liza Fernandez', 'area' => 'Provincial Office', 'email' => 'liza.fernandez@demo.local', 'division' => 'CPD', 'role' => 'employee', 'active' => true],
        ['id' => 'u7', 'name' => 'Ramon Bautista', 'area' => 'Provincial Office', 'email' => 'ramon.bautista@demo.local', 'division' => 'CPD', 'role' => 'employee', 'active' => true],
        ['id' => 'u8', 'name' => 'Grace Aquino', 'area' => 'Provincial Office', 'email' => 'grace.aquino@demo.local', 'division' => 'FAD', 'role' => 'employee', 'active' => true],
        ['id' => 'u9', 'name' => 'Paolo Garcia', 'area' => 'Provincial Office', 'email' => 'paolo.garcia@demo.local', 'division' => 'PMSU', 'role' => 'employee', 'active' => true],
        ['id' => 'u10', 'name' => 'Kristine Ramos', 'area' => 'Provincial Office', 'email' => 'kristine.ramos@demo.local', 'division' => 'HR', 'role' => 'employee', 'active' => true],
    ];

    /**
     * The 61 indicators from "2027 Targets & Monthly Breakdown" in the Excel template.
     * Percentages are stored as fractions (0.95 = 95%).
     *   parentId   = the indicator this one rolls up into (sub-indicators a, b, 1, 2...)
     *   computed   = totalled automatically: {kind: sum} adds up its sub-indicators,
     *                {kind: ratio, num, den} divides one indicator by another.
     *   targetFrom = the target is worked out from another indicator's target.
     *
     * @var array<int, array<string, mixed>>
     */
    public const INDICATORS = [
        ['id' => 'i4', 'no' => 1, 'category' => 'PGS', 'division' => 'SDD', 'name' => 'No. of MSMEs assisted in the priority industries', 'baseline' => 10682, 'target' => 9000, 'type' => 'count', 'parentId' => null, 'computed' => null, 'targetFrom' => ['of' => 'i5', 'factor' => 0.75]],
        ['id' => 'i5', 'no' => 2, 'category' => 'PGS & OORC', 'division' => 'SDD', 'name' => 'Number of MSMEs assisted', 'baseline' => 11711, 'target' => 12000, 'type' => 'count', 'parentId' => null, 'computed' => null],
        ['id' => 'i6', 'no' => 3, 'category' => 'PGS', 'division' => 'CPD', 'name' => 'No. of new and upgraded Bagwis awardees', 'baseline' => 10, 'target' => 27, 'type' => 'count', 'parentId' => null, 'computed' => null],
        ['id' => 'i7', 'no' => 4, 'category' => 'PGS & OORC', 'division' => 'SDD', 'name' => 'No. of investors assisted in the priority industry', 'baseline' => 15, 'target' => 20, 'type' => 'count', 'parentId' => null, 'computed' => null],
        ['id' => 'i8', 'no' => 5, 'category' => 'PGS & OORC', 'division' => 'SDD', 'name' => 'No. of exporters assisted in the priority industry', 'baseline' => 44, 'target' => 50, 'type' => 'count', 'parentId' => null, 'computed' => null],
        ['id' => 'i9', 'no' => 6, 'category' => 'PGS', 'division' => 'SDD', 'name' => 'No. of Negosyo Centers established and maintained', 'baseline' => 45, 'target' => 38, 'type' => 'stock', 'parentId' => null, 'computed' => null],
        ['id' => 'i10', 'no' => 7, 'category' => 'PGS', 'division' => 'SDD', 'name' => '% of provinces, cities, and municipalities with Negosyo Centers', 'baseline' => 0.8, 'target' => 0.76, 'type' => 'percent', 'parentId' => null, 'computed' => null],
        ['id' => 'i11', 'no' => 8, 'category' => 'PGS & OORC', 'division' => 'SDD', 'name' => 'No. of NC clients served', 'baseline' => 14930, 'target' => 15000, 'type' => 'count', 'parentId' => null, 'computed' => null],
        ['id' => 'i12', 'no' => 9, 'category' => 'PGS', 'division' => 'SDD', 'name' => 'Percentage of BMBE certificated issued within prescribed time', 'baseline' => 1, 'target' => 1, 'type' => 'percent', 'parentId' => null, 'computed' => null],
        ['id' => 'i13', 'no' => 10, 'category' => 'PGS', 'division' => 'SDD', 'name' => 'No. of enterprises graduating to the next level', 'baseline' => 4, 'target' => 11, 'type' => 'count', 'parentId' => null, 'computed' => null],
        ['id' => 'i14', 'no' => 11, 'category' => 'PGS', 'division' => 'SDD', 'name' => 'Percentage of registered MSMEs assisted by DTI', 'baseline' => 0.99, 'target' => 0.95, 'type' => 'percent', 'parentId' => null, 'computed' => null],
        ['id' => 'i15', 'no' => 12, 'category' => 'PGS', 'division' => 'SDD', 'name' => 'No. of registered MSMEs assisted', 'baseline' => 11645, 'target' => 8550, 'type' => 'count', 'parentId' => null, 'computed' => null, 'targetFrom' => ['of' => 'i4', 'factorOf' => 'i14']],
        ['id' => 'i16', 'no' => 13, 'category' => 'PGS', 'division' => 'SDD', 'name' => 'Percentage of operational SSFs', 'baseline' => 0.74, 'target' => 0.95, 'type' => 'percent', 'parentId' => null, 'computed' => null],
        ['id' => 'i17', 'no' => 14, 'category' => 'PGS', 'division' => 'SDD', 'name' => 'No. of SSFs established', 'baseline' => 1, 'target' => 2, 'type' => 'count', 'parentId' => null, 'computed' => null],
        ['id' => 'i18', 'no' => 15, 'category' => 'PGS', 'division' => 'SDD', 'name' => 'Percentage of prototypes commercialized (a/b)', 'baseline' => 0.721, 'target' => 0.2455, 'type' => 'percent', 'parentId' => null, 'computed' => ['kind' => 'ratio', 'num' => 'i19', 'den' => 'i20']],
        ['id' => 'i19', 'no' => 16, 'category' => 'PGS', 'division' => 'SDD', 'name' => 'a. No. of prototypes commercialized', 'baseline' => 354, 'target' => 81, 'type' => 'count', 'parentId' => 'i18', 'computed' => null],
        ['id' => 'i20', 'no' => 17, 'category' => 'PGS', 'division' => 'SDD', 'name' => 'b. No. of prototypes developed', 'baseline' => 491, 'target' => 330, 'type' => 'count', 'parentId' => 'i18', 'computed' => ['kind' => 'sum']],
        ['id' => 'i21', 'no' => 18, 'category' => 'PGS', 'division' => 'SDD', 'name' => '1. Fablab', 'baseline' => 218, 'target' => 100, 'type' => 'count', 'parentId' => 'i20', 'computed' => null],
        ['id' => 'i22', 'no' => 19, 'category' => 'PGS', 'division' => 'SDD', 'name' => '2. OTOP', 'baseline' => 221, 'target' => 150, 'type' => 'count', 'parentId' => 'i20', 'computed' => null],
        ['id' => 'i23', 'no' => 20, 'category' => 'PGS', 'division' => 'SDD', 'name' => '3. Others', 'baseline' => 52, 'target' => 80, 'type' => 'count', 'parentId' => 'i20', 'computed' => null],
        ['id' => 'i24', 'no' => 21, 'category' => 'PGS', 'division' => 'SDD', 'name' => 'No. of licenses, certifications, and accreditations obtained to enhance market access and expansion', 'baseline' => 18, 'target' => 18, 'type' => 'count', 'parentId' => null, 'computed' => ['kind' => 'sum']],
        ['id' => 'i25', 'no' => 22, 'category' => 'PGS', 'division' => 'SDD', 'name' => 'a. FDA LTO Registration', 'baseline' => 5, 'target' => 5, 'type' => 'count', 'parentId' => 'i24', 'computed' => null],
        ['id' => 'i26', 'no' => 23, 'category' => 'PGS', 'division' => 'SDD', 'name' => 'b. FDA CPR', 'baseline' => 0, 'target' => 3, 'type' => 'count', 'parentId' => 'i24', 'computed' => null],
        ['id' => 'i27', 'no' => 24, 'category' => 'PGS', 'division' => 'SDD', 'name' => 'c. GS1 barcode', 'baseline' => 3, 'target' => 5, 'type' => 'count', 'parentId' => 'i24', 'computed' => null],
        ['id' => 'i28', 'no' => 25, 'category' => 'PGS', 'division' => 'SDD', 'name' => 'd. Halal Certification', 'baseline' => 0, 'target' => 1, 'type' => 'count', 'parentId' => 'i24', 'computed' => null],
        ['id' => 'i29', 'no' => 26, 'category' => 'PGS', 'division' => 'SDD', 'name' => 'e. Other trade certifications and/or accreditations', 'baseline' => 10, 'target' => 4, 'type' => 'count', 'parentId' => 'i24', 'computed' => null],
        ['id' => 'i30', 'no' => 27, 'category' => 'PGS', 'division' => 'SDD', 'name' => 'No. of MSMEs assisted who obtained license, certification, and/or accreditation to enhance market access and expansion', 'baseline' => 5, 'target' => 35, 'type' => 'count', 'parentId' => null, 'computed' => ['kind' => 'sum']],
        ['id' => 'i31', 'no' => 28, 'category' => 'PGS', 'division' => 'SDD', 'name' => '1. No. of MSMEs with FDA LTO Registration', 'baseline' => 4, 'target' => 23, 'type' => 'count', 'parentId' => 'i30', 'computed' => null],
        ['id' => 'i32', 'no' => 29, 'category' => 'PGS', 'division' => 'SDD', 'name' => '2. No. of MSMEs with FDA CPR', 'baseline' => 0, 'target' => 10, 'type' => 'count', 'parentId' => 'i30', 'computed' => null],
        ['id' => 'i33', 'no' => 30, 'category' => 'PGS', 'division' => 'SDD', 'name' => '3. No. of MSMEs with GS1 barcode', 'baseline' => 1, 'target' => 1, 'type' => 'count', 'parentId' => 'i30', 'computed' => null],
        ['id' => 'i34', 'no' => 31, 'category' => 'PGS', 'division' => 'SDD', 'name' => '4. No. of MSMEs with Halal Certification', 'baseline' => 0, 'target' => 1, 'type' => 'count', 'parentId' => 'i30', 'computed' => null],
        ['id' => 'i35', 'no' => 32, 'category' => 'PGS', 'division' => 'SDD', 'name' => 'No. of marketing events and activities conducted/participated', 'baseline' => 14, 'target' => 7, 'type' => 'count', 'parentId' => null, 'computed' => null],
        ['id' => 'i36', 'no' => 33, 'category' => 'PGS', 'division' => 'SDD', 'name' => 'Sales generated (PhPM) by MSMEs assisted from marketing initiatives and OTOP hubs', 'baseline' => 121.78, 'target' => 45.58, 'type' => 'amount', 'parentId' => null, 'computed' => null],
        ['id' => 'i37', 'no' => 34, 'category' => 'PGS', 'division' => 'SDD', 'name' => 'No. of MSMEs doing e-commerce', 'baseline' => 8331, 'target' => 10000, 'type' => 'stock', 'parentId' => null, 'computed' => null],
        ['id' => 'i38', 'no' => 35, 'category' => 'PGS', 'division' => 'SDD', 'name' => 'No. of IP applications filed', 'baseline' => 26, 'target' => 24, 'type' => 'count', 'parentId' => null, 'computed' => null],
        ['id' => 'i39', 'no' => 36, 'category' => 'PGS', 'division' => 'SDD', 'name' => 'No. of IP applications utilized', 'baseline' => 26, 'target' => 20, 'type' => 'count', 'parentId' => null, 'computed' => null],
        ['id' => 'i40', 'no' => 37, 'category' => 'PGS', 'division' => 'SDD', 'name' => 'No. of franchising activities conducted/participated', 'baseline' => 1, 'target' => 2, 'type' => 'count', 'parentId' => null, 'computed' => null],
        ['id' => 'i41', 'no' => 38, 'category' => 'PGS', 'division' => 'SDD', 'name' => 'No. of MSME developed/turned franchisor', 'baseline' => 0, 'target' => 1, 'type' => 'count', 'parentId' => null, 'computed' => null],
        ['id' => 'i42', 'no' => 39, 'category' => 'PGS', 'division' => 'SDD', 'name' => 'No. of MSME-franchisee assisted', 'baseline' => 2, 'target' => 1, 'type' => 'count', 'parentId' => null, 'computed' => null],
        ['id' => 'i43', 'no' => 40, 'category' => 'PGS', 'division' => 'SDD', 'name' => 'No. of selected mentees', 'baseline' => 20, 'target' => 28, 'type' => 'count', 'parentId' => null, 'computed' => null],
        ['id' => 'i44', 'no' => 41, 'category' => 'PGS', 'division' => 'SDD', 'name' => 'Percentage of mentees who graduated (a+b)', 'baseline' => 0.7143, 'target' => 0.95, 'type' => 'percent', 'parentId' => null, 'computed' => null],
        ['id' => 'i45', 'no' => 42, 'category' => 'PGS', 'division' => 'CPD', 'name' => 'No. of firms monitored (Price Trending)', 'baseline' => 240, 'target' => 240, 'type' => 'count', 'parentId' => null, 'computed' => null],
        ['id' => 'i46', 'no' => 43, 'category' => 'PGS', 'division' => 'CPD', 'name' => 'No. of active LPCCs', 'baseline' => 37, 'target' => 47, 'type' => 'stock', 'parentId' => null, 'computed' => null],
        ['id' => 'i47', 'no' => 44, 'category' => 'PGS & OORC', 'division' => 'CPD', 'name' => 'Percentage of consumer complaints resolved through mediation and arbitration within the prescribed time', 'baseline' => 1, 'target' => 1, 'type' => 'percent', 'parentId' => null, 'computed' => null],
        ['id' => 'i48', 'no' => 45, 'category' => 'PGS', 'division' => 'CPD', 'name' => 'Percentage of violating firms penalized complying with the penalty within the prescribed time as contained in the Final and Executory decision', 'baseline' => 0, 'target' => 0, 'type' => 'percent', 'parentId' => null, 'computed' => null],
        ['id' => 'i49', 'no' => 46, 'category' => 'PGS', 'division' => 'CPD', 'name' => 'Percentage compliance to Fair Trade Laws (FTLs) by monitored firms', 'baseline' => 1, 'target' => 1, 'type' => 'percent', 'parentId' => null, 'computed' => null],
        ['id' => 'i50', 'no' => 47, 'category' => 'PGS', 'division' => 'HR', 'name' => 'Percentage of employees capacitated', 'baseline' => 1, 'target' => 1, 'type' => 'percent', 'parentId' => null, 'computed' => null],
        ['id' => 'i51', 'no' => 48, 'category' => 'PGS', 'division' => 'HR', 'name' => 'Digital Maturity Index', 'baseline' => null, 'target' => 3, 'type' => 'level', 'parentId' => null, 'computed' => null],
        ['id' => 'i52', 'no' => 49, 'category' => 'PGS', 'division' => 'HR', 'name' => 'Employee Experience Rating', 'baseline' => null, 'target' => 0.86, 'type' => 'percent', 'parentId' => null, 'computed' => null],
        ['id' => 'i53', 'no' => 50, 'category' => 'PGS', 'division' => 'PMSU', 'name' => 'Integrated DTS operated and maintained', 'baseline' => 1, 'target' => 1, 'type' => 'stock', 'parentId' => null, 'computed' => null],
        ['id' => 'i54', 'no' => 51, 'category' => 'PGS', 'division' => 'FAD', 'name' => 'Obligations BUR (Obligations/Allotments)', 'baseline' => 0.5, 'target' => 1, 'type' => 'percent', 'parentId' => null, 'computed' => null],
        ['id' => 'i55', 'no' => 52, 'category' => 'PGS', 'division' => 'FAD', 'name' => 'Disbursement BUR (Disbursements/ Obligations)', 'baseline' => 0.76, 'target' => 1, 'type' => 'percent', 'parentId' => null, 'computed' => null],
        ['id' => 'i56', 'no' => 53, 'category' => 'PGS', 'division' => 'PMSU', 'name' => 'Percentage of audit findings addressed', 'baseline' => 1, 'target' => 1, 'type' => 'percent', 'parentId' => null, 'computed' => null],
        ['id' => 'i57', 'no' => 54, 'category' => 'OORC', 'division' => 'SDD', 'name' => 'Number of industry roadmaps, policies, plans,researches, studies and position papers formulated', 'baseline' => 4, 'target' => 6, 'type' => 'count', 'parentId' => null, 'computed' => null],
        ['id' => 'i58', 'no' => 55, 'category' => 'OORC', 'division' => 'SDD', 'name' => 'Number of localization activities, conferences,workshops, consultative sessions and capacity building sessions conducted', 'baseline' => 47, 'target' => 20, 'type' => 'count', 'parentId' => null, 'computed' => null],
        ['id' => 'i59', 'no' => 56, 'category' => 'OORC', 'division' => 'SDD', 'name' => 'Percentage of MSMEs assisted who rate DTI assistance as satisfactory or better', 'baseline' => 1, 'target' => 1, 'type' => 'percent', 'parentId' => null, 'computed' => null],
        ['id' => 'i60', 'no' => 57, 'category' => 'OORC', 'division' => 'CPD', 'name' => 'Number of Price Monitoring Reports submitted within the prescribed time', 'baseline' => 55, 'target' => 60, 'type' => 'count', 'parentId' => null, 'computed' => null],
        ['id' => 'i61', 'no' => 58, 'category' => 'OORC', 'division' => 'CPD', 'name' => 'Percentage of applications for permits/accreditation/ licenses/authorities processed within the prescribed time', 'baseline' => 1, 'target' => 1, 'type' => 'percent', 'parentId' => null, 'computed' => null],
        ['id' => 'i62', 'no' => 59, 'category' => 'OORC', 'division' => 'CPD', 'name' => 'Number of consumer awareness and advocacy initiatives undertaken', 'baseline' => 158, 'target' => 185, 'type' => 'count', 'parentId' => null, 'computed' => null],
        ['id' => 'i63', 'no' => 60, 'category' => 'OORC', 'division' => 'CPD', 'name' => 'Number of consumer education information materials produced', 'baseline' => 10, 'target' => 10, 'type' => 'count', 'parentId' => null, 'computed' => null],
        ['id' => 'i64', 'no' => 61, 'category' => 'OORC', 'division' => 'CPD', 'name' => 'Percentage of clients who rate the DTI advocacy initiatives as satisfactory or better', 'baseline' => 1, 'target' => 0.98, 'type' => 'percent', 'parentId' => null, 'computed' => null],
    ];

    private DateTimeZone $zone;

    /** @var \Closure(): float */
    private \Closure $rand;

    /**
     * Budgets of the sample activities, by type of expense: [UACS, amount, fund source].
     *
     * @var array<string, array<int, array{0: string, 1: int, 2: string}>>
     */
    public const SAMPLE_BUDGETS = [
        'Join the provincial trade fair with assisted MSMEs (sample entry)' => [
            ['5029905001', 60000, 'DTI-NC'],
            ['5029904000', 25000, 'DTI-NC'],
            ['5029902000', 15000, 'DTI Regular Fund'],
            ['5020101000', 30000, 'LGU'],
            ['5029903000', 20000, 'DTI-NC'],
        ],
        'Mentoring sessions for selected mentees (sample entry)' => [
            ['5029903000', 44800, 'DTI Regular Fund'],
            ['5021199000', 28000, 'DTI Regular Fund'],
            ['5020301000', 7200, 'DTI Regular Fund'],
        ],
        'Negosyo Center client orientation days (sample entry)' => [
            ['5029907000', 12000, 'DTI-NC'],
            ['5029902000', 12000, 'LGU'],
        ],
    ];

    public function __construct(private ?string $today = null, ?string $timezone = null)
    {
        $this->zone = new DateTimeZone($timezone ?? 'Asia/Manila');
    }

    /**
     * Builds everything. Same result every time.
     *
     * @return array{users: array<int, array<string, mixed>>, plans: array<int, array<string, mixed>>, audit: array<int, array<string, mixed>>, notifications: array<int, array<string, mixed>>}
     */
    public function build(): array
    {
        $this->rand = self::mulberry32(2027);
        $users = array_map(fn (array $user) => $user + ['username' => Usernames::suggest($user['name'], $user['area'])], self::USERS);
        $indicators = self::INDICATORS;
        Targets::resolve($indicators);

        // 1. Assign each indicator to one or two staff of its division and split the target.
        //    Clients served (i11) is split between every Negosyo Center.
        $allocations = $this->assign($indicators, $users, everyone: ['i11']);
        // Quarterly targets typed into the Excel's "CPD - Per Person Breakdown" sheet, plus two
        // breakdowns that don't match the annual target yet, so the Monthly sum variance has something to show.
        $excelQuarters = ['i6' => [7, 10, 10, 0], 'i60' => [15, 15, 15, 15], 'i63' => [3, 3, 3, 1], 'i62' => [45, 45, 0, 0], 'i58' => [6, 6, 6, 6]];
        foreach ($excelQuarters as $id => $quarters) {
            if (isset($allocations[$id])) {
                $allocations[$id] = Targets::quarterTargets(array_keys($allocations[$id]), $quarters);
            }
        }

        // 2. Monthly reports for the months that have already closed.
        $today = $this->today !== null && $this->today !== ''
            ? new DateTimeImmutable($this->today.' 09:00:00', $this->zone)
            : new DateTimeImmutable('now', $this->zone);
        $closed = (int) $today->format('Y') === self::SEED_YEAR ? (int) $today->format('n') - 1 : 0;
        $lastClosed = $closed - 1;
        $lastMonthPlan = [
            'u1' => 'mixed', 'u2' => 'submitted', 'u3' => 'none', 'u4' => 'approved', 'u5' => 'submitted',
            'u6' => 'none', 'u7' => 'oneReturned', 'u8' => 'submitted', 'u9' => 'submitted', 'u10' => 'submitted', 'u11' => 'submitted', 'u12' => 'approved',
        ];
        $proofNames = ['Attendance sheet', 'Activity photos', 'Client log', 'Accomplishment memo', 'Monitoring form'];
        $submissions = [];
        $perUserLastCount = [];
        $sid = 1;

        $valueFor = function (array $ind, float $planned, float $factor, int $m): float|int {
            if ($ind['type'] === 'percent') {
                if (! $ind['target']) {
                    return 0;
                }

                return min(1, Targets::jsRound($ind['target'] * (0.84 + ($this->rand)() * 0.18) * 1000) / 1000);
            }
            if ($ind['type'] === 'level') {
                return $m < 2 ? 2 : 3;
            }
            if ($ind['type'] === 'stock') {
                return Targets::jsRound($planned * min(1, $factor + 0.3));
            }
            $v = $planned * $factor * (0.8 + ($this->rand)() * 0.4);

            return $ind['type'] === 'amount' ? Targets::jsRound($v * 100) / 100 : max(0, Targets::jsRound($v));
        };

        foreach ($indicators as $ind) {
            $alloc = $allocations[$ind['id']] ?? null;
            if (! $alloc) {
                continue;
            }
            foreach (array_keys($alloc) as $uid) {
                $factor = 0.55 + ($this->rand)() * 0.75;
                for ($m = 0; $m <= $lastClosed; $m++) {
                    $isLast = $m === $lastClosed;
                    $status = 'approved';
                    $comment = '';
                    if (! $isLast && $uid !== 'u1' && ($this->rand)() < 0.03) {
                        continue; // an occasional missed report
                    }
                    if ($isLast) {
                        $plan = $lastMonthPlan[$uid];
                        $c = $perUserLastCount[$uid] = ($perUserLastCount[$uid] ?? -1) + 1;
                        if ($plan === 'none') {
                            continue;
                        }
                        if ($plan === 'submitted') {
                            $status = 'submitted';
                        }
                        if ($plan === 'mixed') {
                            if ($c >= 1 && $c <= 3) {
                                continue;
                            }
                            $status = $c === 0 ? 'returned' : ($c % 2 === 0 ? 'approved' : 'submitted');
                        }
                        if ($plan === 'oneReturned' && $c === 0) {
                            $status = 'returned';
                        }
                        if ($status === 'returned') {
                            $comment = 'Please attach the attendance sheets for the trainings you counted.';
                        }
                    }
                    $value = $valueFor($ind, (float) $alloc[$uid][$m], $factor, $m);
                    [$submitted, $reviewed] = $this->reportTimes(self::SEED_YEAR, $m);
                    $nFiles = $ind['type'] === 'percent' ? 1 : 1 + (int) floor(($this->rand)() * 2);
                    $reviewedOrReturned = $status === 'approved' || $status === 'returned';
                    $remarks = ($this->rand)() < 0.15 ? 'Includes walk-in clients served at the Negosyo Center.' : '';
                    $attachments = [];
                    for ($i = 0; $i < $nFiles; $i++) {
                        $attachments[] = [
                            'name' => $proofNames[($m + $i) % count($proofNames)].' '.self::MONTHS[$m].' '.self::SEED_YEAR.'.pdf',
                            'size' => 120000 + (int) floor(($this->rand)() * 900000),
                            'type' => 'application/pdf',
                            'sample' => true, // demo data: there is no real file behind it
                        ];
                    }
                    $submissions[] = [
                        'id' => 's'.$sid++,
                        'userId' => $uid,
                        'indicatorId' => $ind['id'],
                        'month' => $m,
                        'value' => $value,
                        'remarks' => $remarks,
                        'attachments' => $attachments,
                        'status' => $status,
                        'submittedAt' => $submitted,
                        'reviewedAt' => $reviewedOrReturned ? $reviewed : null,
                        'reviewerId' => $reviewedOrReturned ? 'u0' : null,
                        'comment' => $comment,
                    ];
                }
            }
        }

        // 3. Activities & budget (the first four come from the CPD rows of the Excel file).
        //    An activity stands on its own: it isn't tied to an indicator. Its budget is the total of its
        //    expenses, and each expense has its own fund source.
        $activities = [];
        foreach ([
            ['userId' => 'u5', 'activity' => 'Conduct weekly and monthly price and supply monitoring', 'from' => 0, 'to' => 11],
            ['userId' => 'u6', 'activity' => 'Process applications for permits and accreditation within the prescribed time', 'from' => 0, 'to' => 11],
            ['userId' => 'u7', 'activity' => 'Run info dissemination activities and consumer awareness and advocacy initiatives', 'from' => 0, 'to' => 11],
            ['userId' => 'u5', 'activity' => 'Produce consumer education information materials', 'from' => 0, 'to' => 11],
            ['userId' => 'u1', 'activity' => 'Join the provincial trade fair with assisted MSMEs (sample entry)', 'from' => 6, 'to' => 6],
            ['userId' => 'u1', 'activity' => 'Mentoring sessions for selected mentees (sample entry)', 'from' => 2, 'to' => 9],
            ['userId' => 'u1', 'activity' => 'Negosyo Center client orientation days (sample entry)', 'from' => 0, 'to' => 11],
        ] as $i => $activity) {
            $activities[] = ['id' => 'a'.($i + 1)] + $activity + ['allocations' => self::sampleBudget($activity['activity'])];
        }

        // 4. History: one entry per action, like a real system would have recorded.
        $audit = [];
        $lid = 1;
        $log = function (string $at, ?string $userId, string $action, array $refs = [], string $detail = '') use (&$audit, &$lid): void {
            $audit[] = ['id' => 'l'.$lid++, 'at' => $at, 'userId' => $userId, 'year' => self::SEED_YEAR, 'action' => $action, 'refs' => $refs, 'detail' => $detail];
        };
        $names = array_column($indicators, 'name', 'id');
        $log($this->localIso(self::SEED_YEAR - 1, 11, 15, 9, 12), 'u0', 'plan.created', ['planYear' => self::SEED_YEAR], '61 indicators from the Action Plan Excel template');
        $others = array_values(array_filter($users, fn ($u) => $u['id'] !== 'u0'));
        foreach ($others as $i => $u) {
            $log($this->localIso(self::SEED_YEAR - 1, 11, 16, 9, 30 + $i), 'u0', 'user.added', ['aboutUserId' => $u['id'], 'aboutName' => $u['name']]);
        }
        $employeeIds = array_values(array_map(fn ($u) => $u['id'], array_filter($users, fn ($u) => $u['role'] === 'employee')));
        $log($this->localIso(self::SEED_YEAR - 1, 11, 18, 14, 5), 'u0', 'allocation.saved', ['aboutUserIds' => $employeeIds], 'Split all '.self::SEED_YEAR.' targets between staff and months');
        $log($this->localIso(self::SEED_YEAR - 1, 11, 20, 10, 0), 'u0', 'plan.published', ['planYear' => self::SEED_YEAR]);
        foreach ($submissions as $s) {
            $refs = ['submissionId' => $s['id'], 'indicatorId' => $s['indicatorId'], 'indicatorName' => $names[$s['indicatorId']] ?? '', 'month' => $s['month'], 'value' => $s['value'], 'aboutUserId' => $s['userId']];
            if ($s['submittedAt']) {
                $log($s['submittedAt'], $s['userId'], 'report.submitted', $refs);
            }
            if ($s['status'] === 'approved' || $s['status'] === 'returned') {
                $log($s['reviewedAt'], $s['reviewerId'], 'review.'.$s['status'], $refs + ['comment' => $s['comment']]);
            }
        }
        foreach ($activities as $i => $a) {
            $log($this->localIso(self::SEED_YEAR, 0, 8 + $i, 10, 15), $a['userId'], 'activity.added', ['activity' => $a['activity'], 'aboutUserId' => $a['userId']]);
        }
        self::sortNewestFirst($audit);

        // 5. Notifications, one per event, for the most recent month's reports.
        $notifications = [];
        $nid = 1;
        $admins = array_values(array_map(fn ($u) => $u['id'], array_filter($users, fn ($u) => $u['role'] === 'admin' && $u['active'])));
        foreach ($submissions as $s) {
            if ($s['month'] !== $lastClosed) {
                continue;
            }
            foreach ($admins as $admin) {
                $notifications[] = [
                    'id' => 'n'.$nid++, 'to' => $admin, 'year' => self::SEED_YEAR, 'type' => 'submitted', 'actorId' => $s['userId'], 'submissionId' => $s['id'],
                    'indicatorId' => $s['indicatorId'], 'month' => $s['month'], 'at' => $s['submittedAt'], 'read' => $s['status'] !== 'submitted',
                ];
            }
            if ($s['status'] === 'approved' || $s['status'] === 'returned') {
                $notifications[] = [
                    'id' => 'n'.$nid++, 'to' => $s['userId'], 'year' => self::SEED_YEAR, 'type' => $s['status'], 'actorId' => $s['reviewerId'], 'submissionId' => $s['id'],
                    'indicatorId' => $s['indicatorId'], 'month' => $s['month'], 'at' => $s['reviewedAt'], 'comment' => $s['comment'], 'read' => $s['status'] === 'approved',
                ];
            }
        }

        // Each plan year keeps its own indicators, targets, reports and activities.
        $plans = [
            self::SEED_YEAR => [
                'year' => self::SEED_YEAR, 'status' => 'published', 'createdAt' => $this->localIso(self::SEED_YEAR - 1, 11, 15),
                'indicators' => $indicators, 'allocations' => $allocations, 'submissions' => $submissions, 'activities' => $activities,
            ],
        ];

        // 6. A finished previous year, so there is history to look back on.
        $past = $this->buildPastYear(self::SEED_YEAR - 1, $indicators, $users);
        $plans[$past['plan']['year']] = $past['plan'];
        array_push($audit, ...$past['audit']);
        self::sortNewestFirst($audit);

        return ['users' => $users, 'plans' => $plans, 'audit' => $audit, 'notifications' => $notifications];
    }

    /**
     * The expenses of a sample activity, or none.
     *
     * @return array<int, array{id: string, uacs: string, expense: string, amount: int, source: string}>
     */
    public static function sampleBudget(string $activity): array
    {
        $lines = [];
        foreach (self::SAMPLE_BUDGETS[$activity] ?? [] as $i => [$uacs, $amount, $source]) {
            $lines[] = ['id' => 'b'.($i + 1), 'uacs' => $uacs, 'expense' => config('tracker.expense_types')[$uacs] ?? '', 'amount' => $amount, 'source' => $source];
        }

        return $lines;
    }

    /**
     * A complete sample plan for a past year. Its targets are set near the accomplishments
     * in the 2027 baseline column, and all 12 months are reported and approved.
     *
     * @param  array<int, array<string, mixed>>  $nextIndicators
     * @param  array<int, array<string, mixed>>  $users
     * @return array{plan: array<string, mixed>, audit: array<int, array<string, mixed>>}
     */
    private function buildPastYear(int $year, array $nextIndicators, array $users): array
    {
        $this->rand = self::mulberry32($year);
        $nice = fn (float $x): float => $x >= 1000 ? Targets::jsRound($x / 50) * 50 : ($x >= 100 ? Targets::jsRound($x / 5) * 5 : Targets::jsRound($x));
        $indicators = array_map(function (array $ind) use ($nice) {
            $b = $ind['baseline'];
            if ($ind['computed']) {
                $target = null;
            } elseif ($b === null) {
                $target = $ind['type'] === 'level' ? 2 : $ind['target'];
            } elseif ($ind['type'] === 'percent') {
                $target = min(1, Targets::jsRound(($b + 0.02) * 100) / 100);
            } elseif ($ind['type'] === 'amount') {
                $target = Targets::jsRound($b * 1.05 * 100) / 100;
            } elseif ($ind['type'] === 'stock') {
                $target = $b;
            } else {
                $target = max(1, $nice($b * 1.05));
            }

            return ['baseline' => null, 'target' => $target] + $ind;
        }, $nextIndicators);
        Targets::resolve($indicators);
        $allocations = $this->assign($indicators, $users);
        $baselines = array_column($nextIndicators, 'baseline', 'id');

        $submissions = [];
        $audit = [];
        $sid = 1;
        $lid = 1;
        $log = function (string $at, ?string $userId, string $action, array $refs = [], string $detail = '') use (&$audit, &$lid, $year): void {
            $audit[] = ['id' => "p{$year}-".$lid++, 'at' => $at, 'userId' => $userId, 'year' => $year, 'action' => $action, 'refs' => $refs, 'detail' => $detail];
        };
        $log($this->localIso($year - 1, 11, 12, 9, 0), 'u0', 'plan.created', ['planYear' => $year], 'Sample plan for the previous year');
        $log($this->localIso($year - 1, 11, 19, 15, 0), 'u0', 'plan.published', ['planYear' => $year]);
        foreach ($indicators as $ind) {
            $alloc = $allocations[$ind['id']] ?? null;
            if (! $alloc) {
                continue;
            }
            $baseline = $baselines[$ind['id']] ?? null;
            $full = $baseline !== null ? $baseline * 12 / 11 : null; // Nov figure -> full year
            foreach (array_keys($alloc) as $uid) {
                $share = array_sum(array_map(fn ($v) => (float) $v, $alloc[$uid]));
                $isSum = Targets::isSumType($ind);
                $factor = $isSum && $full ? $full / $ind['target'] : 0.88 + ($this->rand)() * 0.2;
                // Counts and amounts: spread this person's yearly total over the 12 months, keeping whole numbers.
                $monthly = $isSum ? $this->spreadOverMonths($share * $factor * (0.96 + ($this->rand)() * 0.08), $ind['type'] === 'amount' ? 2 : 0) : null;
                for ($m = 0; $m < 12; $m++) {
                    if ($ind['type'] === 'percent') {
                        $value = min(1, Targets::jsRound(($ind['target'] ?: 0.9) * (0.9 + ($this->rand)() * 0.12) * 1000) / 1000);
                    } elseif ($ind['type'] === 'level') {
                        $value = 2;
                    } elseif ($ind['type'] === 'stock') {
                        $value = Targets::jsRound($alloc[$uid][$m] * (0.92 + ($this->rand)() * 0.08));
                    } else {
                        $value = $monthly[$m];
                    }
                    [$submitted, $reviewed] = $this->reportTimes($year, $m);
                    $s = [
                        'id' => "s{$year}-".$sid++, 'userId' => $uid, 'indicatorId' => $ind['id'], 'month' => $m, 'value' => $value, 'remarks' => '',
                        'attachments' => [['name' => 'Accomplishment memo '.self::MONTHS[$m]." {$year}.pdf", 'size' => 150000 + (int) floor(($this->rand)() * 500000), 'type' => 'application/pdf', 'sample' => true]],
                        'status' => 'approved', 'submittedAt' => $submitted, 'reviewedAt' => $reviewed, 'reviewerId' => 'u0', 'comment' => '',
                    ];
                    $submissions[] = $s;
                    $refs = ['submissionId' => $s['id'], 'indicatorId' => $ind['id'], 'indicatorName' => $ind['name'], 'month' => $m, 'value' => $value, 'aboutUserId' => $uid];
                    $log($s['submittedAt'], $uid, 'report.submitted', $refs);
                    $log($s['reviewedAt'], 'u0', 'review.approved', $refs + ['comment' => '']);
                }
            }
        }

        return [
            'plan' => [
                'year' => $year, 'status' => 'published', 'createdAt' => $this->localIso($year - 1, 11, 12),
                'indicators' => $indicators, 'allocations' => $allocations, 'submissions' => $submissions, 'activities' => [],
            ],
            'audit' => $audit,
        ];
    }

    /**
     * Assigns each reportable indicator to one or two staff of its division and splits its target.
     *
     * @param  array<int, array<string, mixed>>  $indicators
     * @param  array<int, array<string, mixed>>  $users
     * @param  array<int, string>  $everyone  indicators split between everyone in their division instead
     * @return array<string, array<string, array<int, float>>>
     */
    private function assign(array $indicators, array $users, array $everyone = []): array
    {
        $allocations = [];
        $counter = [];
        foreach ($indicators as $ind) {
            if ($ind['computed']) {
                continue;
            }
            $staff = array_values(array_map(fn ($u) => $u['id'], array_filter($users, fn ($u) => $u['role'] === 'employee' && $u['division'] === $ind['division'])));
            if (! $staff) {
                continue;
            }
            $k = $counter[$ind['division']] = ($counter[$ind['division']] ?? -1) + 1;
            $n = count($staff);
            $assignees = $n === 1 ? $staff : [$staff[$k % $n], $staff[($k + 1) % $n]];
            $allocations[$ind['id']] = Targets::splitTarget($ind, in_array($ind['id'], $everyone, true) ? $staff : $assignees);
        }

        return $allocations;
    }

    /**
     * When a month's report was submitted (early the following month) and reviewed (1 to 3 days later).
     *
     * @return array{0: string, 1: string}
     */
    private function reportTimes(int $year, int $month): array
    {
        $day = 1 + (int) floor(($this->rand)() * 4);
        $hour = 9 + (int) floor(($this->rand)() * 8);
        $minute = (int) floor(($this->rand)() * 60);
        $submitted = $this->local($year, $month + 1, $day, $hour, $minute);
        $reviewed = $submitted->modify('+'.((1 + (int) floor(($this->rand)() * 3)) * 86400).' seconds');

        return [self::iso($submitted), self::iso($reviewed)];
    }

    /**
     * Splits a yearly total into 12 uneven monthly amounts that still add up to it.
     *
     * @return array<int, float>
     */
    private function spreadOverMonths(float $total, int $decimals): array
    {
        $f = 10 ** $decimals;
        $units = max(0, (int) Targets::jsRound($total * $f));
        $weights = [];
        for ($i = 0; $i < 12; $i++) {
            $weights[] = 0.6 + ($this->rand)() * 0.8;
        }
        $sum = array_sum($weights);
        $raw = array_map(fn ($x) => ($units * $x) / $sum, $weights);
        $out = array_map(fn ($x) => (int) floor($x), $raw);
        $left = $units - array_sum($out);
        $order = [];
        foreach ($raw as $i => $x) {
            $order[] = [$x - floor($x), $i];
        }
        usort($order, fn ($a, $b) => $b[0] <=> $a[0]);
        foreach ($order as [, $i]) {
            if ($left > 0) {
                $out[$i]++;
                $left--;
            }
        }

        return array_map(fn ($x) => $x / $f, $out);
    }

    /**
     * Newest first; entries with the same time keep their order (like JavaScript's stable sort).
     *
     * @param  array<int, array<string, mixed>>  $entries
     */
    private static function sortNewestFirst(array &$entries): void
    {
        usort($entries, fn ($a, $b) => strcmp((string) $b['at'], (string) $a['at']));
    }

    /**
     * Like JavaScript's new Date(year, month0, day, hour, minute) in the office's time zone.
     */
    private function local(int $year, int $month0, int $day, int $hour = 0, int $minute = 0): DateTimeImmutable
    {
        return (new DateTimeImmutable('now', $this->zone))->setDate($year, $month0 + 1, $day)->setTime($hour, $minute, 0, 0);
    }

    private function localIso(int $year, int $month0, int $day, int $hour = 0, int $minute = 0): string
    {
        return self::iso($this->local($year, $month0, $day, $hour, $minute));
    }

    private static function iso(DateTimeImmutable $date): string
    {
        return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }

    /**
     * mulberry32: a small seeded random number generator (same numbers as the prototype).
     *
     * @return \Closure(): float
     */
    private static function mulberry32(int $seed): \Closure
    {
        $state = $seed & 0xFFFFFFFF;

        return function () use (&$state): float {
            $state = ($state + 0x6D2B79F5) & 0xFFFFFFFF;
            $t = self::imul($state ^ ($state >> 15), 1 | $state);
            $t = (($t + self::imul($t ^ ($t >> 7), 61 | $t)) & 0xFFFFFFFF) ^ $t;

            return (($t ^ ($t >> 14)) & 0xFFFFFFFF) / 4294967296;
        };
    }

    /**
     * JavaScript's Math.imul on unsigned 32-bit values.
     */
    private static function imul(int $a, int $b): int
    {
        $a &= 0xFFFFFFFF;
        $b &= 0xFFFFFFFF;

        return (($a & 0xFFFF) * $b + ((($a >> 16) * $b) & 0xFFFF) * 65536) & 0xFFFFFFFF;
    }
}
