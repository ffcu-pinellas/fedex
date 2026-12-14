<?php

namespace App\Services;

/**
 * Pure-PHP PDF417 (ISO/IEC 15438) encoder used by {@see PdfLabelService} for the 2-D
 * barcode in the middle of the FedEx Express 4x6 label.
 *
 * Geometry is locked to the FedEx sample label `2026_12_12_Labels-101380.PDF`:
 *   20 rows x 13 data columns = 260 codewords (pass 12 columns for the brief's
 *   12 x 20 = 240 variant), start pattern 81111113, stop pattern 711311121,
 *   290 ink modules per row + 2 quiet modules each side => 294 px,
 *   3 px per row printed at rows 3..62 of a 294 x 64 1-bit raster, embedded as a
 *   /DeviceGray 8bpc image at `cm 205.8 0 0 64 37.56 532.04`.
 *
 * NOTE ON COLUMN COUNT — the task brief asked for "12 data columns x 20 rows = 240
 * codewords" and "290 modules/row".  Those two numbers are inconsistent: 290 ink
 * modules = 17 (start) + 17 (left row indicator) + N*17 (data) + 17 (right row
 * indicator) + 18 (stop) only for N = 13, and the sample raster is provably 13
 * columns: each of its 20 rows has 139 run-length transitions
 * (= quiet + 8 start + 8 LRI + 13*8 data + 8 RRI + 9 stop + quiet) and its row
 * indicators decode as columns=13, rows=20, ECC level 5 (64 EC codewords,
 * symbol length descriptor 196 => 196 + 64 = 260).  The default here is therefore
 * the sample-exact 13 x 20 = 260; `$columns = 12` reproduces the brief's layout.
 *
 * No Composer packages: the ISO Annex A codeword pattern table and the Annex F
 * Reed-Solomon generator coefficients are embedded as generated constants below.
 */
final class Pdf417
{
    /** @var string start pattern run-lengths (17 modules) */
    public const START_PATTERN = '81111113';
    /** @var string stop pattern run-lengths (18 modules) */
    public const STOP_PATTERN = '711311121';

    public const DEFAULT_COLUMNS = 13;   // sample-exact; brief said 12 (see class docblock)
    public const DEFAULT_ROWS = 20;
    public const DEFAULT_ECC_LEVEL = 5;  // 2^(5+1) = 64 error-correction codewords (sample)

    public const IMAGE_WIDTH = 294;      // 2 quiet + 290 ink modules + 2 quiet
    public const IMAGE_HEIGHT = 64;      // 3 top quiet rows + 20*3 data rows + 1 bottom quiet row
    public const ROW_HEIGHT = 3;         // px per symbol row
    public const QUIET_MODULES = 2;      // px of quiet zone on each side
    public const TOP_QUIET_ROWS = 3;     // matches the sample raster (white rows 0..2)
    public const BOTTOM_QUIET_ROWS = 1;  // matches the sample raster (white row 63)

    public const BYTE_LATCH = 924;        // mode latch, byte count is a multiple of 6
    public const BYTE_LATCH_PADDED = 901; // mode latch, byte count is not a multiple of 6
    public const PAD = 900;               // pad codeword

    /** @var string ISO/IEC 15438 Annex A, 3 clusters x 929 codewords, 5 hex chars each */
    private const PATTERN_HEX =         '1d5c01eaf01f57c1d4e01ea781f53e1a8c01d4701a860150401a830150201adc01d6f01eb7c1ace01d6781eb3e158c01' .
        'ac701586015dc01aef01d77c15ce01ae781d73e15c701ae3c15ef01af7c15e781af3e15f7c1f5fa1d2e01e9781f4be1a' .
        '4c01d2701e93c1a4601d238148401a4301d21c148201a418148101a6e01d3781e9be14cc01a6701d33c14c601a6381d3' .
        '1e14c301a61c14ee01a7781d3be14e701a73c14e381a71e14f781a7be14f3c14f1e1a2c01d1701e8bc1a2601d1381e89' .
        'e144401a2301d11c144201a2181441014408146c01a3701d1bc146601a3381d19e146301a31c146181460c147701a3bc' .
        '147381a39e1471c147bc1a1601d0b81e85e142401a1301d09c142201a1181d08e142101a10c142081a106143601a1b81' .
        'd0de143301a19c143181a18e1430c143061a1de1438e141401a0b01d05c141201a0981d04e141101a08c141081a08614' .
        '104141b0141981418c140a01d02e1a04c1a046140821cae01e5781f2be194c01ca701e53c194601ca381e51e12840194' .
        '3012820196e01cb781e5be12cc0196701cb3c12c601963812c3012c1812ee0197781cbbe12e701973c12e3812e1c12f7' .
        '8197be12f3c12fbe1dac01ed701f6bc1da601ed381f69e1b4401da301ed1c1b4201da181ed0e1b4101da0c192c01c970' .
        '1e4bc1b6c0192601c9381e49e1b6601db381ed9e16c4012420192181c90e16c201b61816c10126c0193701c9bc16ec01' .
        '2660193381c99e16e601b7381db9e16e301261816e1812770193bc16f70127381939e16f381b79e16f1c127bc16fbc12' .
        '79e16f9e1d9601ecb81f65e1b2401d9301ec9c1b2201d9181ec8e1b2101d90c1b2081b204191601c8b81e45e1b360191' .
        '301c89c16640122201d99c1c88e16620122101910c166101b30c191061220412360191b81c8de16760123301919c1673' .
        '01b39c1918e167181230c12306123b8191de167b81239c1679c1238e1678e167de1b1401d8b01ec5c1b1201d8981ec4e' .
        '1b1101d88c1b1081d8861b1041b10212140190b01c85c1634012120190981c84e163201b1981d8ce1631012108190861' .
        '63081b18616304121b0190dc163b012198190ce163981b1ce1638c1218616386163dc163ce1b0a01d8581ec2e1b0901d' .
        '84c1b0881d8461b0841b082120a0190581c82e161a0120901904c161901b0cc1904616188120841618412082120d8161' .
        'd8161cc161c61d82c1d8261b0421902c12048160c8160c4160c218ac01c5701e2bc18a601c5381144018a301c51c1142' .
        '018a181141011408116c018b701c5bc1166018b381c59e1163018b1c116181160c1177018bbc1173818b9e1171c117bc' .
        '1179e1cd601e6b81f35e19a401cd301e69c19a201cd181e68e19a101cd0c19a081cd06189601c4b81e25e19b60189301' .
        'c49c13640112201cd9c1c48e1362019b181890c13610112081360811360189b81c4de13760113301cdde1373019b9c18' .
        '98e137181130c1370c113b8189de137b81139c1379c1138e113de137de1dd401eeb01f75c1dd201ee981f74e1dd101ee' .
        '8c1dd081ee861dd04199401ccb01e65c1bb40199201eedc1e64e1bb201dd981eece1bb10199081cc861bb081dd861990' .
        '211140188b01c45c1334011120188981c44e1774013320199981ccce177201bb981ddce1888617710133081998617708' .
        '11102111b0188dc133b011198188ce177b013398199ce177981bbce1118613386111dc133dc111ce177dc133ce1dca01' .
        'ee581f72e1dc901ee4c1dc881ee461dc841dc82198a01cc581e62e1b9a0198901ee6e1b9901dccc1cc461b988198841b' .
        '984198821b982110a0188581c42e131a0110901884c173a013190198cc18846173901b9cc11084173881318411082131' .
        '82110d81886e131d8110cc173d8131cc110c6173cc131c6110ee173ee1dc501ee2c1dc481ee261dc441dc42198501cc2' .
        'c1b8d0198481cc261b8c81dc661b8c4198421b8c2110501882c130d01104818826171d0130c819866171c81b8e611042' .
        '171c4130c2171c2130ec171ec171e61ee161dc221cc1619824198221102813068170e811022130621856010a40185301' .
        '0a20185181c28e10a101850c10a081850610b60185b81c2de10b301859c10b181858e10b0c10b0610bb8185de10b9c10' .
        'b8e10bde18d401c6b01e35c18d201c69818d101c68c18d081c68618d0410940184b01c25c11b40109201c6dc1c24e11b' .
        '2018d981c6ce11b10109081848611b0818d8610902109b0184dc11bb010998184ce11b9818dce11b8c10986109dc11bd' .
        'c109ce11bce1cea01e7581f3ae1ce901e74c1ce881e7461ce841ce8218ca01c65819da018c901c64c19d901cecc1c646' .
        '19d8818c8419d8418c8219d82108a018458119a0108901c66e13ba01199018ccc1844613b9019dcc1088413b88119841' .
        '088211982108d81846e119d8108cc13bd8119cc108c613bcc119c6108ee119ee13bee1ef501f7ac1ef481f7a61ef441e' .
        'f421ce501e72c1ded01ef6c1e7261dec81ef661dec41ce421dec218c501c62c19cd018c481c6261bdd019cc81ce661bd' .
        'c81dee618c421bdc419cc21bdc2108501842c118d01084818426139d0118c818c6617bd0139c819ce61084217bc81bde' .
        '6118c217bc41086c118ec10866139ec118e617bec139e617be61ef281f7961ef241ef221ce281e7161de681ef361de64' .
        '1ce221de6218c281c61619c6818c241bce819c6418c221bce419c621bce210828184161186818c36138e811864108221' .
        '79e8138e411862179e4138e2179e211876179f61ef121de341de3219c341bc741bc721183413874178f4178f21054010' .
        '52018298105101050810504105b0105981058c10586105dc105ce186a0186901c34c186881c3461868418682104a0182' .
        '5810da0186d81824c10d90186cc10d88186c610d841048210d82104d81826e10dd8186ee10dcc104c610dc6104ee10de' .
        'e1c7501c7481c7441c7421865018ed01c76c1c32618ec81c76618ec41864218ec21045010cd0104481822611dd010cc8' .
        '1044411dc810cc41044211dc410cc21046c10cec1046611dec10ce611de61e7a81e7a41e7a21c7281cf681e7b61cf641' .
        'c7221cf62186281c31618e681c73619ee818e641862219ee418e6219ee2104281821610c681863611ce810c641042213' .
        'de811ce410c6213de411ce21043610c7611cf613df61f7d41f7d21e7941efb41e7921efb21c7141cf341c7121df741cf' .
        '321df721861418e341861219e7418e321bef41f5601fab81ea401f5301fa9c1ea201f5181fa8e1ea101f50c1ea081f50' .
        '61ea041eb601f5b81fade1d6401eb301f59c1d6201eb181f58e1d6101eb0c1d6081eb061d6041d7601ebb81f5de1ae40' .
        '1d7301eb9c1ae201d7181eb8e1ae101d70c1ae081d7061ae041af601d7b81ebde15e401af301d79c15e201af181d78e1' .
        '5e101af0c15e081af0615f601afb81d7de15f301af9c15f181af8e15f0c15fb81afde15f9c15f8e1e9401f4b01fa5c1e' .
        '9201f4981fa4e1e9101f48c1e9081f4861e9041e9021d3401e9b01f4dc1d3201e9981f4ce1d3101e98c1d3081e9861d3' .
        '041d3021a7401d3b01e9dc1a7201d3981e9ce1a7101d38c1a7081d3861a7041a70214f401a7b01d3dc14f201a7981d3c' .
        'e14f101a78c14f081a78614f0414fb01a7dc14f981a7ce14f8c14f8614fdc14fce1e8a01f4581fa2e1e8901f44c1e888' .
        '1f4461e8841e8821d1a01e8d81f46e1d1901e8cc1d1881e8c61d1841d1821a3a01d1d81e8ee1a3901d1cc1a3881d1c61' .
        'a3841a382147a01a3d81d1ee147901a3cc147881a3c61478414782147d81a3ee147cc147c6147ee1e8501f42c1e8481f' .
        '4261e8441e8421d0d01e86c1d0c81e8661d0c41d0c21a1d01d0ec1a1c81d0e61a1c41a1c2143d01a1ec143c81a1e6143' .
        'c4143c2143ec143e61e8281f4161e8241e8221d0681e8361d0641d0621a0e81d0761a0e41a0e2141e81a0f6141e4141e' .
        '21e8141e8121d0341d0321a0741a0721e5401f2b01f95c1e5201f2981f94e1e5101f28c1e5081f2861e5041e5021cb40' .
        '1e5b01f2dc1cb201e5981f2ce1cb101e58c1cb081e5861cb041cb02197401cbb01e5dc197201cb981e5ce197101cb8c1' .
        '97081cb86197041970212f40197b01cbdc12f20197981cbce12f101978c12f081978612f0412fb0197dc12f98197ce12' .
        'f8c12f8612fdc12fce1f6a01fb5816bf01f6901fb4c169f81f6881fb46168fc1f6841f6821e4a01f2581f92e1eda01e4' .
        '901fb6e1ed901f6cc1f2461ed881e4841ed841e4821ed821c9a01e4d81f26e1dba01c9901e4cc1db901edcc1e4c61db8' .
        '81c9841db841c9821db82193a01c9d81e4ee1b7a0193901c9cc1b7901dbcc1c9c61b788193841b784193821b782127a0' .
        '193d81c9ee16fa012790193cc16f901b7cc193c616f881278416f8412782127d8193ee16fd8127cc16fcc127c616fc61' .
        '27ee1f6501fb2c165f81f6481fb26164fc1f6441647e1f6421e4501f22c1ecd01e4481f2261ecc81f6661ecc41e4421e' .
        'cc21c8d01e46c1d9d01c8c81e4661d9c81ece61d9c41c8c21d9c2191d01c8ec1b3d0191c81c8e61b3c81d9e61b3c4191' .
        'c21b3c2123d0191ec167d0123c8191e6167c81b3e6167c4123c2167c2123ec167ec123e6167e61f6281fb16162fc1f62' .
        '41627e1f6221e4281f2161ec681f6361ec641e4221ec621c8681e4361d8e81c8641d8e41c8621d8e2190e81c8761b1e8' .
        '1d8f61b1e4190e21b1e2121e8190f6163e8121e4163e4121e2163e2121f6163f61f6141617e1f6121e4141ec341e4121' .
        'ec321c8341d8741c8321d872190741b0f4190721b0f2120f4161f4120f2161f21f60a1e40a1ec1a1c81a1d83a1903a1b' .
        '07a1e2a01f1581f8ae1e2901f14c1e2881f1461e2841e2821c5a01e2d81f16e1c5901e2cc1c5881e2c61c5841c58218b' .
        'a01c5d81e2ee18b901c5cc18b881c5c618b8418b82117a018bd81c5ee1179018bcc1178818bc61178411782117d818be' .
        'e117cc117c6117ee1f3501f9ac135f81f3481f9a6134fc1f3441347e1f3421e2501f12c1e6d01e2481f1261e6c81f366' .
        '1e6c41e2421e6c21c4d01e26c1cdd01c4c81e2661cdc81e6e61cdc41c4c21cdc2189d01c4ec19bd0189c81c4e619bc81' .
        'cde619bc4189c219bc2113d0189ec137d0113c8189e6137c819be6137c4113c2137c2113ec137ec113e6137e61fba817' .
        '5f01bafc1fba4174f81ba7e1fba21747c1743e1f3281f996132fc1f7681fbb6176fc1327e1f7641f3221767e1f7621e2' .
        '281f1161e6681e2241eee81f7761e2221eee41e6621eee21c4681e2361cce81c4641dde81cce41c4621dde41cce21dde' .
        '2188e81c476199e8188e41bbe8199e4188e21bbe4199e21bbe2111e8188f6133e8111e4177e8133e4111e2177e4133e2' .
        '177e2111f6133f61fb94172f81b97e1fb921727c1723e1f3141317e1f7341f3121737e1f7321e2141e6341e2121ee741' .
        'e6321ee721c4341cc741c4321dcf41cc721dcf218874198f4188721b9f4198f21b9f2110f4131f4110f2173f4131f217' .
        '3f21fb8a1717c1713e1f30a1f71a1e20a1e61a1ee3a1c41a1cc3a1dc7a1883a1987a1b8fa1107a130fa171fa170be1e1' .
        '501f0ac1e1481f0a61e1441e1421c2d01e16c1c2c81e1661c2c41c2c2185d01c2ec185c81c2e6185c4185c210bd0185e' .
        'c10bc8185e610bc410bc210bec10be61f1a81f8d611afc1f1a411a7e1f1a21e1281f0961e3681e1241e3641e1221e362' .
        '1c2681e1361c6e81c2641c6e41c2621c6e2184e81c27618de8184e418de4184e218de2109e8184f611be8109e411be41' .
        '09e211be2109f611bf61f9d413af819d7e1f9d213a7c13a3e1f1941197e1f3b41f19213b7e1f3b21e1141e3341e1121e' .
        '7741e3321e7721c2341c6741c2321cef41c6721cef21847418cf41847219df418cf219df2108f4119f4108f213bf4119' .
        'f213bf217af01bd7c17a781bd3e17a3c17a1e1f9ca1397c1fbda17b7c1393e17b3e1f18a1f39a1f7ba1e10a1e31a1e73' .
        'a1ef7a1c21a1c63a1ce7a1defa1843a18c7a19cfa1bdfa1087a118fa139fa179781bcbe1793c1791e138be179be178bc' .
        '1789e1785e1e0a81e0a41e0a21c1681e0b61c1641c162182e81c176182e4182e2105e8182f6105e4105e2105f61f0d41' .
        '0d7e1f0d21e0941e1b41e0921e1b21c1341c3741c1321c37218274186f418272186f2104f410df4104f210df21f8ea11' .
        'd7c11d3e1f0ca1f1da1e08a1e19a1e3ba1c11a1c33a1c77a1823a1867a18efa1047a10cfa11dfa13d7819ebe13d3c13d' .
        '1e11cbe13dbe17d701bebc17d381be9e17d1c17d0e13cbc17dbc13c9e17d9e17cb81be5e17c9c17c8e13c5e17cde17c5' .
        'c17c4e17c2e1c0b41c0b21817418172102f4102f21e0da1c09a1c1ba1813a1837a1027a106fa10ebe11ebc11e9e13eb8' .
        '19f5e13e9c13e8e11e5e13ede17eb01bf5c17e981bf4e17e8c17e8613e5c17edc13e4e17ece17e581bf2e17e4c17e461' .
        '3e2e17e6e17e2c17e2610f5e11f5c11f4e13f5819fae13f4c13f4611f2e13f6e13f2c13f261abe01d5f8153c01a9f01d' .
        '4fc151e01a8f81d47e150f01a87c150781fad015be01adf81fac8159f01acfc1fac4158f81ac7e1fac21587c1f5d01fa' .
        'ec15df81f5c81fae615cfc1f5c415c7e1f5c21ebd01f5ec1ebc81f5e61ebc41ebc21d7d01ebec1d7c81ebe61d7c41d7c' .
        '21afd01d7ec1afc81d7e61afc414bc01a5f01d2fc149e01a4f81d27e148f01a47c148781a43e1483c1fa6814df01a6fc' .
        '1fa6414cf81a67e1fa6214c7c14c3e1f4e81fa7614efc1f4e414e7e1f4e21e9e81f4f61e9e41e9e21d3e81e9f61d3e41' .
        'd3e21a7e81d3f61a7e41a7e2145e01a2f81d17e144f01a27c144781a23e1443c1441e1fa34146f81a37e1fa321467c14' .
        '63e1f4741477e1f4721e8f41e8f21d1f41d1f21a3f41a3f2142f01a17c142781a13e1423c1421e1fa1a1437c1433e1f4' .
        '3a1e87a1d0fa141781a0be1413c1411e141be140bc1409e12bc0195f01cafc129e0194f81ca7e128f01947c128781943' .
        'e1283c1f96812df0196fc1f96412cf81967e1f96212c7c12c3e1f2e81f97612efc1f2e412e7e1f2e21e5e81f2f61e5e4' .
        '1e5e21cbe81e5f61cbe41cbe2197e81cbf6197e4197e21b5e01daf81ed7e169c01b4f01da7c168e01b4781da3e168701' .
        'b43c168381b41e1681c125e0192f81c97e16de0124f01927c16cf01b67c1923e16c781243c16c3c1241e16c1e1f93412' .
        '6f81937e1fb741f93216ef81267c1fb7216e7c1263e16e3e1f2741277e1f6f41f27216f7e1f6f21e4f41edf41e4f21ed' .
        'f21c9f41dbf41c9f21dbf2193f4193f2165c01b2f01d97c164e01b2781d93e164701b23c164381b21e1641c1640e122f' .
        '01917c166f0122781913e166781b33e1663c1221e1661e1f91a1237c1fb3a1677c1233e1673e1f23a1f67a1e47a1ecfa' .
        '1c8fa1d9fa191fa162e01b1781d8be162701b13c162381b11e1621c1620e12178190be163781213c1633c1211e1631e1' .
        '21be163be161701b0bc161381b09e1611c1610e120bc161bc1209e1619e160b81b05e1609c1608e1205e160de1605c16' .
        '04e115e018af81c57e114f018a7c1147818a3e1143c1141e1f8b4116f818b7e1f8b21167c1163e1f1741177e1f1721e2' .
        'f41e2f21c5f41c5f218bf418bf2135c019af01cd7c134e019a781cd3e1347019a3c1343819a1e1341c1340e112f01897' .
        'c136f0112781893e1367819b3e1363c1121e1361e1f89a1137c1f9ba1377c1133e1373e1f13a1f37a1e27a1e6fa1c4fa' .
        '1cdfa189fa1bae01dd781eebe174c01ba701dd3c174601ba381dd1e174301ba1c174181ba0e1740c132e0199781ccbe1' .
        '76e0132701993c176701bb3c1991e176381321c1761c1320e1760e11178188be133781113c177781333c1111e1773c13' .
        '31e1771e111be133be177be172c01b9701dcbc172601b9381dc9e172301b91c172181b90e1720c1720613170198bc173' .
        '70131381989e173381b99e1731c1310e1730e110bc131bc1109e173bc1319e1739e171601b8b81dc5e171301b89c1711' .
        '81b88e1710c17106130b81985e171b81309c1719c1308e1718e1105e130de171de170b01b85c170981b84e1708c17086' .
        '1305c170dc1304e170ce170581b82e1704c170461302e1706e1702c1702610af01857c10a781853e10a3c10a1e10b7c1' .
        '0b3e1f0ba1e17a1c2fa185fa11ae018d781c6be11a7018d3c11a3818d1e11a1c11a0e10978184be11b781093c11b3c10' .
        '91e11b1e109be11bbe13ac019d701cebc13a6019d381ce9e13a3019d1c13a1819d0e13a0c13a061197018cbc13b70119' .
        '3818c9e13b381191c13b1c1190e13b0e108bc119bc1089e13bbc1199e13b9e1bd601deb81ef5e17a401bd301de9c17a2' .
        '01bd181de8e17a101bd0c17a081bd0617a041396019cb81ce5e17b601393019c9c17b301bd9c19c8e17b181390c17b0c' .
        '1390617b06118b818c5e139b81189c17bb81399c1188e17b9c1398e17b8e1085e118de139de17bde179401bcb01de5c1' .
        '79201bc981de4e179101bc8c179081bc861790417902138b019c5c179b01389819c4e179981bcce1798c138861798611' .
        '85c138dc1184e179dc138ce179ce178a01bc581de2e178901bc4c178881bc4617884178821385819c2e178d81384c178' .
        'cc13846178c61182e1386e178ee178501bc2c178481bc2617844178421382c1786c1382617866178281bc16178241782' .
        '2138161783610578182be1053c1051e105be10d70186bc10d381869e10d1c10d0e104bc10dbc1049e10d9e11d6018eb8' .
        '1c75e11d3018e9c11d1818e8e11d0c11d0610cb81865e11db810c9c11d9c10c8e11d8e1045e10cde11dde13d4019eb01' .
        'cf5c13d2019e981cf4e13d1019e8c13d0819e8613d0413d0211cb018e5c13db011c9818e4e13d9819ece13d8c11c8613' .
        'd8610c5c11cdc10c4e13ddc11cce13dce1bea01df581efae1be901df4c1be881df461be841be8213ca019e581cf2e17d' .
        'a013c9019e4c17d901becc19e4617d8813c8417d8413c8217d8211c5818e2e13cd811c4c17dd813ccc11c4617dcc13cc' .
        '617dc610c2e11c6e13cee17dee1be501df2c1be481df261be441be4213c5019e2c17cd013c4819e2617cc81be6617cc4' .
        '13c4217cc211c2c13c6c11c2617cec13c6617ce61be281df161be241be2213c2819e1617c6813c2417c6413c2217c621' .
        '1c1613c3617c761be141be1213c1417c3413c1217c32102bc1029e106b81835e1069c1068e1025e106de10eb01875c10' .
        'e981874e10e8c10e861065c10edc1064e10ece11ea018f581c7ae11e9018f4c11e8818f4611e8411e8210e581872e11e' .
        'd818f6e11ecc10e4611ec61062e10e6e11eee19f501cfac19f481cfa619f4419f4211e5018f2c13ed019f6c18f2613ec' .
        '811e4413ec411e4213ec210e2c11e6c10e2613eec11e6613ee61dfa81efd61dfa41dfa219f281cf961bf6819f241bf64' .
        '19f221bf6211e2818f1613e6811e2417ee813e6411e2217ee413e6217ee210e1611e3613e7617ef61df941df9219f141' .
        'bf3419f121bf3211e1413e3411e1217e7413e3217e721df8a19f0a1bf1a11e0a13e1a17e3a1035c1034e10758183ae10' .
        '74c107461032e1076e10f50187ac10f48187a610f4410f421072c10f6c1072610f6618fa81c7d618fa418fa210f28187' .
        '9611f6818fb611f6410f2211f621071610f3611f761cfd41cfd218f9419fb418f9219fb210f1411f3410f1213f7411f3' .
        '213f721cfca18f8a19f9a10f0a11f1a13f3a103ac103a6107a8183d6107a4107a210396107b6187d4187d21079410fb4' .
        '1079210fb21c7ea';

    /** @var array<int, array<int, int>> ISO/IEC 15438 Annex F generator coefficients per ECC level */
    private const EC_COEFFICIENTS = [
        [27, 917],
        [522, 568, 723, 809],
        [237, 308, 436, 284, 646, 653, 428, 379],
        [274, 562, 232, 755, 599, 524, 801, 132, 295, 116, 442, 428, 295, 42, 176, 65],
        [361, 575, 922, 525, 176, 586, 640, 321, 536, 742, 677, 742, 687, 284, 193, 517, 273, 494, 263, 147, 593, 800, 571, 320, 803, 133, 231, 390, 685, 330, 63, 410],
        [539, 422, 6, 93, 862, 771, 453, 106, 610, 287, 107, 505, 733, 877, 381, 612, 723, 476, 462, 172, 430, 609, 858, 822, 543, 376, 511, 400, 672, 762, 283, 184, 440, 35, 519, 31, 460, 594, 225, 535, 517, 352, 605, 158, 651, 201, 488, 502, 648, 733, 717, 83, 404, 97, 280, 771, 840, 629, 4, 381, 843, 623, 264, 543],
        [521, 310, 864, 547, 858, 580, 296, 379, 53, 779, 897, 444, 400, 925, 749, 415, 822, 93, 217, 208, 928, 244, 583, 620, 246, 148, 447, 631, 292, 908, 490, 704, 516, 258, 457, 907, 594, 723, 674, 292, 272, 96, 684, 432, 686, 606, 860, 569, 193, 219, 129, 186, 236, 287, 192, 775, 278, 173, 40, 379, 712, 463, 646, 776, 171, 491, 297, 763, 156, 732, 95, 270, 447, 90, 507, 48, 228, 821, 808, 898, 784, 663, 627, 378, 382, 262, 380, 602, 754, 336, 89, 614, 87, 432, 670, 616, 157, 374, 242, 726, 600, 269, 375, 898, 845, 454, 354, 130, 814, 587, 804, 34, 211, 330, 539, 297, 827, 865, 37, 517, 834, 315, 550, 86, 801, 4, 108, 539],
        [524, 894, 75, 766, 882, 857, 74, 204, 82, 586, 708, 250, 905, 786, 138, 720, 858, 194, 311, 913, 275, 190, 375, 850, 438, 733, 194, 280, 201, 280, 828, 757, 710, 814, 919, 89, 68, 569, 11, 204, 796, 605, 540, 913, 801, 700, 799, 137, 439, 418, 592, 668, 353, 859, 370, 694, 325, 240, 216, 257, 284, 549, 209, 884, 315, 70, 329, 793, 490, 274, 877, 162, 749, 812, 684, 461, 334, 376, 849, 521, 307, 291, 803, 712, 19, 358, 399, 908, 103, 511, 51, 8, 517, 225, 289, 470, 637, 731, 66, 255, 917, 269, 463, 830, 730, 433, 848, 585, 136, 538, 906, 90, 2, 290, 743, 199, 655, 903, 329, 49, 802, 580, 355, 588, 188, 462, 10, 134, 628, 320, 479, 130, 739, 71, 263, 318, 374, 601, 192, 605, 142, 673, 687, 234, 722, 384, 177, 752, 607, 640, 455, 193, 689, 707, 805, 641, 48, 60, 732, 621, 895, 544, 261, 852, 655, 309, 697, 755, 756, 60, 231, 773, 434, 421, 726, 528, 503, 118, 49, 795, 32, 144, 500, 238, 836, 394, 280, 566, 319, 9, 647, 550, 73, 914, 342, 126, 32, 681, 331, 792, 620, 60, 609, 441, 180, 791, 893, 754, 605, 383, 228, 749, 760, 213, 54, 297, 134, 54, 834, 299, 922, 191, 910, 532, 609, 829, 189, 20, 167, 29, 872, 449, 83, 402, 41, 656, 505, 579, 481, 173, 404, 251, 688, 95, 497, 555, 642, 543, 307, 159, 924, 558, 648, 55, 497, 10],
        [352, 77, 373, 504, 35, 599, 428, 207, 409, 574, 118, 498, 285, 380, 350, 492, 197, 265, 920, 155, 914, 299, 229, 643, 294, 871, 306, 88, 87, 193, 352, 781, 846, 75, 327, 520, 435, 543, 203, 666, 249, 346, 781, 621, 640, 268, 794, 534, 539, 781, 408, 390, 644, 102, 476, 499, 290, 632, 545, 37, 858, 916, 552, 41, 542, 289, 122, 272, 383, 800, 485, 98, 752, 472, 761, 107, 784, 860, 658, 741, 290, 204, 681, 407, 855, 85, 99, 62, 482, 180, 20, 297, 451, 593, 913, 142, 808, 684, 287, 536, 561, 76, 653, 899, 729, 567, 744, 390, 513, 192, 516, 258, 240, 518, 794, 395, 768, 848, 51, 610, 384, 168, 190, 826, 328, 596, 786, 303, 570, 381, 415, 641, 156, 237, 151, 429, 531, 207, 676, 710, 89, 168, 304, 402, 40, 708, 575, 162, 864, 229, 65, 861, 841, 512, 164, 477, 221, 92, 358, 785, 288, 357, 850, 836, 827, 736, 707, 94, 8, 494, 114, 521, 2, 499, 851, 543, 152, 729, 771, 95, 248, 361, 578, 323, 856, 797, 289, 51, 684, 466, 533, 820, 669, 45, 902, 452, 167, 342, 244, 173, 35, 463, 651, 51, 699, 591, 452, 578, 37, 124, 298, 332, 552, 43, 427, 119, 662, 777, 475, 850, 764, 364, 578, 911, 283, 711, 472, 420, 245, 288, 594, 394, 511, 327, 589, 777, 699, 688, 43, 408, 842, 383, 721, 521, 560, 644, 714, 559, 62, 145, 873, 663, 713, 159, 672, 729, 624, 59, 193, 417, 158, 209, 563, 564, 343, 693, 109, 608, 563, 365, 181, 772, 677, 310, 248, 353, 708, 410, 579, 870, 617, 841, 632, 860, 289, 536, 35, 777, 618, 586, 424, 833, 77, 597, 346, 269, 757, 632, 695, 751, 331, 247, 184, 45, 787, 680, 18, 66, 407, 369, 54, 492, 228, 613, 830, 922, 437, 519, 644, 905, 789, 420, 305, 441, 207, 300, 892, 827, 141, 537, 381, 662, 513, 56, 252, 341, 242, 797, 838, 837, 720, 224, 307, 631, 61, 87, 560, 310, 756, 665, 397, 808, 851, 309, 473, 795, 378, 31, 647, 915, 459, 806, 590, 731, 425, 216, 548, 249, 321, 881, 699, 535, 673, 782, 210, 815, 905, 303, 843, 922, 281, 73, 469, 791, 660, 162, 498, 308, 155, 422, 907, 817, 187, 62, 16, 425, 535, 336, 286, 437, 375, 273, 610, 296, 183, 923, 116, 667, 751, 353, 62, 366, 691, 379, 687, 842, 37, 357, 720, 742, 330, 5, 39, 923, 311, 424, 242, 749, 321, 54, 669, 316, 342, 299, 534, 105, 667, 488, 640, 672, 576, 540, 316, 486, 721, 610, 46, 656, 447, 171, 616, 464, 190, 531, 297, 321, 762, 752, 533, 175, 134, 14, 381, 433, 717, 45, 111, 20, 596, 284, 736, 138, 646, 411, 877, 669, 141, 919, 45, 780, 407, 164, 332, 899, 165, 726, 600, 325, 498, 655, 357, 752, 768, 223, 849, 647, 63, 310, 863, 251, 366, 304, 282, 738, 675, 410, 389, 244, 31, 121, 303, 263],
    ];

    /** @var array<int, array<int, int>>|null decoded pattern table: [cluster][codeword] => 17/18-bit module mask */
    private static ?array $patterns = null;

    /**
     * Full PDF417 codeword stream: symbol length descriptor, data codewords, 900 padding,
     * then error-correction codewords.  Length is always $rows * $columns.
     *
     * @return array<int, int>
     */
    public static function codewords(string $data, ?int $columns = null, ?int $rows = null, ?int $eccLevel = null): array
    {
        $columns = $columns ?? self::DEFAULT_COLUMNS;
        $rows = $rows ?? self::DEFAULT_ROWS;
        $eccLevel = $eccLevel ?? self::DEFAULT_ECC_LEVEL;
        self::validate($columns, $rows, $eccLevel);

        $ecCount = 1 << ($eccLevel + 1);
        $total = $columns * $rows;
        $dataCount = $total - $ecCount;       // data codewords including the length descriptor
        $payload = self::byteCompaction($data);
        if (count($payload) + 1 > $dataCount) {
            throw new \InvalidArgumentException(sprintf(
                'PDF417 payload too large: %d data codewords do not fit %dx%d with ECC level %d (%d codewords)',
                count($payload) + 1, $columns, $rows, $eccLevel, $dataCount
            ));
        }

        $dataWords = array_merge([0], $payload);
        while (count($dataWords) < $dataCount) {
            $dataWords[] = self::PAD;
        }
        $dataWords[0] = count($dataWords);     // symbol length descriptor includes itself

        return array_merge($dataWords, self::errorCorrection($dataWords, $eccLevel));
    }

    /**
     * The logical symbol matrix: $rows x $columns codeword values (data + EC, row-major,
     * row and column indicators excluded) exactly as they appear in the symbol.
     *
     * @return array<int, array<int, int>>
     */
    public static function matrix(string $data, ?int $columns = null, ?int $rows = null, ?int $eccLevel = null): array
    {
        $columns = $columns ?? self::DEFAULT_COLUMNS;
        $rows = $rows ?? self::DEFAULT_ROWS;
        $words = self::codewords($data, $columns, $rows, $eccLevel);

        return array_chunk($words, $columns);
    }

    /**
     * Render the 294 x 64 raster as DeviceGray 8-bit samples (0x00 = black module,
     * 0xFF = white), ready to be embedded as a /DeviceGray /BitsPerComponent 8 image.
     */
    public static function render(string $data, ?int $columns = null, ?int $rows = null, ?int $eccLevel = null): string
    {
        $columns = $columns ?? self::DEFAULT_COLUMNS;
        $rows = $rows ?? self::DEFAULT_ROWS;
        $eccLevel = $eccLevel ?? self::DEFAULT_ECC_LEVEL;
        self::validate($columns, $rows, $eccLevel);

        $width = self::IMAGE_WIDTH;
        $height = self::IMAGE_HEIGHT;
        $pixels = array_fill(0, $width * $height, 0); // 0 = white
        $matrix = self::matrix($data, $columns, $rows, $eccLevel);

        for ($row = 0; $row < $rows; $row++) {
            $cluster = $row % 3;
            [$left, $right] = self::rowIndicators($row, $rows, $columns, $eccLevel);
            $units = array_merge(
                [['start', 0]],
                [['word', $left]],
                array_map(fn (int $v): array => ['word', $v], $matrix[$row]),
                [['word', $right]],
                [['stop', 0]]
            );
            $x = self::QUIET_MODULES;
            $y0 = self::TOP_QUIET_ROWS + $row * self::ROW_HEIGHT;
            foreach ($units as [$kind, $value]) {
                if ($kind === 'start') {
                    $pattern = 0x1fea8;   // 81111113
                    $modules = 17;
                } elseif ($kind === 'stop') {
                    $pattern = 0x3fa29;   // 711311121
                    $modules = 18;
                } else {
                    $pattern = self::pattern($cluster, $value);
                    $modules = 17;
                }
                for ($bit = $modules - 1; $bit >= 0; $bit--) {
                    if ((($pattern >> $bit) & 1) === 1) {
                        for ($dy = 0; $dy < self::ROW_HEIGHT; $dy++) {
                            $pixels[($y0 + $dy) * $width + $x] = 1;
                        }
                    }
                    $x++;
                }
            }
            // 2 quiet modules remain on the right; the next row starts at x = QUIET_MODULES again.
        }

        $out = '';
        $count = $width * $height;
        for ($i = 0; $i < $count; $i++) {
            $out .= $pixels[$i] === 1 ? "\x00" : "\xFF";
        }

        return $out;
    }

    /**
     * Compact one ModuleMask integer (17/18 bits) for one codeword value in a given cluster.
     */
    private static function pattern(int $cluster, int $value): int
    {
        if (self::$patterns === null) {
            self::$patterns = [];
            for ($c = 0; $c < 3; $c++) {
                for ($v = 0; $v < 929; $v++) {
                    $offset = ($c * 929 + $v) * 5;
                    self::$patterns[$c][$v] = (int) hexdec(substr(self::PATTERN_HEX, $offset, 5));
                }
            }
        }

        return self::$patterns[$cluster][$value] ?? 0;
    }

    /**
     * ISO 15438 row indicator codeword values for a row (left, right).
     *
     * @return array{0: int, 1: int}
     */
    private static function rowIndicators(int $row, int $rows, int $columns, int $eccLevel): array
    {
        $cluster = $row % 3;
        $block = intdiv($row, 3);              // 0..(rows/3-1)
        $rowsMinus1 = $rows - 1;
        $colsMinus1 = $columns - 1;
        $rowsThird = intdiv($rowsMinus1, 3);
        $rowsRemainder = $rowsMinus1 % 3;
        $eccBase = $eccLevel * 3;

        return match ($cluster) {
            0 => [30 * $block + $rowsThird, 30 * $block + $colsMinus1],
            1 => [30 * $block + $eccBase + $rowsRemainder, 30 * $block + $rowsThird],
            default => [30 * $block + $colsMinus1, 30 * $block + $eccBase + $rowsRemainder],
        };
    }

    /**
     * ISO/IEC 15438 chapter 4.4.3 byte compaction.
     *
     * @return array<int, int>
     */
    private static function byteCompaction(string $data): array
    {
        if ($data === '') {
            $data = '0';
        }
        $length = strlen($data);
        $words = [$length % 6 === 0 ? self::BYTE_LATCH : self::BYTE_LATCH_PADDED];
        $i = 0;
        while ($i + 6 <= $length) {
            $value = 0;
            for ($j = 0; $j < 6; $j++) {
                $value = ($value << 8) | ord($data[$i + $j]);
            }
            $group = [];
            for ($j = 0; $j < 5; $j++) {
                $group[$j] = $value % 900;
                $value = intdiv($value, 900);
            }
            for ($j = 4; $j >= 0; $j--) {
                $words[] = $group[$j];
            }
            $i += 6;
        }
        // Fewer than 6 trailing bytes: each byte is emitted directly (a byte < 900 is a valid codeword).
        for (; $i < $length; $i++) {
            $words[] = ord($data[$i]);
        }

        return $words;
    }

    /**
     * Reed-Solomon error correction over GF(929), ISO/IEC 15438 chapter 4.10 / Annex F.
     *
     * @param array<int, int> $dataWords data codewords including the symbol length descriptor
     * @return array<int, int>
     */
    private static function errorCorrection(array $dataWords, int $eccLevel): array
    {
        $k = 1 << ($eccLevel + 1);
        $coefficients = self::EC_COEFFICIENTS[$eccLevel];
        $e = array_fill(0, $k, 0);
        $length = count($dataWords);
        for ($i = 0; $i < $length; $i++) {
            $t1 = ($dataWords[$i] + $e[$k - 1]) % 929;
            for ($j = $k - 1; $j >= 1; $j--) {
                $t2 = ($t1 * $coefficients[$j]) % 929;
                $e[$j] = ($e[$j - 1] + 929 - $t2) % 929;
            }
            $t2 = ($t1 * $coefficients[0]) % 929;
            $e[0] = (929 - $t2) % 929;
        }

        $out = [];
        for ($j = $k - 1; $j >= 0; $j--) {
            $out[] = $e[$j] === 0 ? 0 : 929 - $e[$j];
        }

        return $out;
    }

    private static function validate(int $columns, int $rows, int $eccLevel): void
    {
        if ($columns < 1 || $columns > 30) {
            throw new \InvalidArgumentException('PDF417 column count must be between 1 and 30');
        }
        if ($rows < 3 || $rows > 90) {
            throw new \InvalidArgumentException('PDF417 row count must be between 3 and 90');
        }
        if ($eccLevel < 0 || $eccLevel > 8) {
            throw new \InvalidArgumentException('PDF417 ECC level must be between 0 and 8');
        }
        if ($rows * $columns < 1 << ($eccLevel + 1)) {
            throw new \InvalidArgumentException('PDF417 symbol smaller than its error-correction codewords');
        }
    }
}
