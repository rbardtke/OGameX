<?php

namespace Modules\Orion\GameConstants;

/**
 * Orion's items (live shop, December 2026): Orion Resource and Ship Boosters, the Anomaly Computer and Lithium
 * Production. Registered into the item catalogue (ItemService::registerItems()) while Orion is enabled; same shapes
 * as ItemConstants::TYPES and ItemConstants::ITEMS.
 */
final class OrionItemConstants
{
    /**
     * @var array<string, array{category: string, resource: string|null, value: int|null}>
     */
    public const array TYPES = [
        'anomaly_computer_gold' => ['category' => 'anomaly_computer', 'resource' => null, 'value' => null],
        'lithium_production_epic_x2' => ['category' => 'lithium_production', 'resource' => null, 'value' => 2],
        'orion_resource_booster_10' => ['category' => 'orion_resource_booster', 'resource' => null, 'value' => 10],
        'orion_resource_booster_15' => ['category' => 'orion_resource_booster', 'resource' => null, 'value' => 15],
        'orion_resource_booster_20' => ['category' => 'orion_resource_booster', 'resource' => null, 'value' => 20],
        'orion_resource_booster_25' => ['category' => 'orion_resource_booster', 'resource' => null, 'value' => 25],
        'orion_resource_booster_30' => ['category' => 'orion_resource_booster', 'resource' => null, 'value' => 30],
        'orion_resource_booster_35' => ['category' => 'orion_resource_booster', 'resource' => null, 'value' => 35],
        'orion_resource_booster_40' => ['category' => 'orion_resource_booster', 'resource' => null, 'value' => 40],
        'orion_ship_booster_10' => ['category' => 'orion_ship_booster', 'resource' => null, 'value' => 10],
        'orion_ship_booster_15' => ['category' => 'orion_ship_booster', 'resource' => null, 'value' => 15],
        'orion_ship_booster_20' => ['category' => 'orion_ship_booster', 'resource' => null, 'value' => 20],
        'orion_ship_booster_25' => ['category' => 'orion_ship_booster', 'resource' => null, 'value' => 25],
        'orion_ship_booster_30' => ['category' => 'orion_ship_booster', 'resource' => null, 'value' => 30],
        'orion_ship_booster_35' => ['category' => 'orion_ship_booster', 'resource' => null, 'value' => 35],
        'orion_ship_booster_40' => ['category' => 'orion_ship_booster', 'resource' => null, 'value' => 40],
    ];

    /**
     * @var array<string, array{type: string, rarity: string, duration: int|null, price: int|null, image: string, image_fallback: string}>
     */
    public const array ITEMS = [
        '7c801b76735ec9b9a9ecd87e14fcf4a2e3760877' => ['type' => 'anomaly_computer_gold', 'rarity' => 'rare', 'duration' => 2592000, 'price' => 1000000, 'image' => '514911148bf4ad1df0a2af2fde394180c5a4316a.png', 'image_fallback' => '8487e61fccef8f910ff474a7ea503f10bfb44d94.png'],
        'cd897a1018a8de0a89bedf2daf183d9ae46e3f9c' => ['type' => 'anomaly_computer_gold', 'rarity' => 'uncommon', 'duration' => 604800, 'price' => 250000, 'image' => '8bc2747d038134079d0d9e6f7a7c13405775509a.png', 'image_fallback' => '9bb699e3e0a4e9de9835c260c73aa421c3b4dbd2.png'],
        'c422d49932c7412f5be793b08448682825e9a24e' => ['type' => 'lithium_production_epic_x2', 'rarity' => 'uncommon', 'duration' => 604800, 'price' => 250000, 'image' => '6968fb14df69551da1b21729fb41214b6eeee423.png', 'image_fallback' => 'b647196c1d25da66412d696f8b4ac5145af9b77d.png'],
        '4926b2e5d5dfdc90ee70f0f6df7ce5918b1912d8' => ['type' => 'orion_resource_booster_10', 'rarity' => 'uncommon', 'duration' => 604800, 'price' => 75000, 'image' => 'b24795fe2c7f178223df409321b145e27aca6e9b.png', 'image_fallback' => '2c1a545e085575a1a22c64af60b2628c2e42bc0d.png'],
        '70240a5c8a57a9420f7960c5b89c0385740ff139' => ['type' => 'anomaly_computer_gold', 'rarity' => 'epic', 'duration' => 7776000, 'price' => 2500000, 'image' => 'd093aec4b26e698bccdf61296cbdae54e3bb097d.png', 'image_fallback' => 'f4e6a79a1f366c2bffb6289131618ce125a85169.png'],
        'a80cec392618105d8cea33f68d162e49b31879a4' => ['type' => 'lithium_production_epic_x2', 'rarity' => 'epic', 'duration' => 7776000, 'price' => 2500000, 'image' => 'b3febfc07e03d7b5ed921ad7788a63cac0e48494.png', 'image_fallback' => 'b6298546656b8dbcf11bdd3d73b8ea456a3d53f2.png'],
        '9a72c2e24199485f37219c36738018255f47d97f' => ['type' => 'orion_resource_booster_10', 'rarity' => 'epic', 'duration' => 7776000, 'price' => 700000, 'image' => 'd7cb8974858f4737b63cdf2299f1f2764a1436da.png', 'image_fallback' => '2320533305e24c6069cf3a5cb10715116e7cb0f6.png'],
        '2418861d30e6a54814d26101572991f2df837ab8' => ['type' => 'lithium_production_epic_x2', 'rarity' => 'rare', 'duration' => 2592000, 'price' => 1000000, 'image' => '3836e4675eb43b13bec40e15ad396872a137a30e.png', 'image_fallback' => '0f889bb8d2935db27ff276b58ee96bb2e721f9a5.png'],
        '535cd2dc648da7849a0bd34e199afc7a6945fce2' => ['type' => 'orion_resource_booster_10', 'rarity' => 'rare', 'duration' => 2592000, 'price' => 290000, 'image' => '6e458f8331c4e5fd3183a316d8ab0485b3aec07c.png', 'image_fallback' => 'e760ec96389ca1c9110f15a1c4a78636a857d792.png'],
        '5475a85e882ea3cc5774a793d49df03a592bcf6e' => ['type' => 'orion_resource_booster_15', 'rarity' => 'rare', 'duration' => 2592000, 'price' => 400000, 'image' => 'a7fc8e157be1d90a3493b4021b02b7978b58de40.png', 'image_fallback' => 'f15eed8cff8491a6d2e044acbf5ce44f395b8992.png'],
        '56e58e413257b1147d86885e65575cb5ccb15dcc' => ['type' => 'orion_resource_booster_15', 'rarity' => 'uncommon', 'duration' => 604800, 'price' => 112500, 'image' => '068b587f77399d3695bbfcaf45d999294f1c1955.png', 'image_fallback' => '4bab98cb364906c6b010425aba5ce8ac9c4d1f69.png'],
        'c45a4c321ce61d13bfd7ffac38e5e2632b7e40d6' => ['type' => 'orion_resource_booster_20', 'rarity' => 'uncommon', 'duration' => 604800, 'price' => 145000, 'image' => '82ab177c21058f730ba4aa6caf52a3284e8bf0f5.png', 'image_fallback' => '5732563df91bc107adb357f419e8ad9e107c6830.png'],
        '3397f16ff1a1caffdea3c97b2e8d3368a8d3bf99' => ['type' => 'orion_resource_booster_25', 'rarity' => 'uncommon', 'duration' => 604800, 'price' => 180000, 'image' => 'e3f20b6d807d701cd049483ef563d94645fc2e13.png', 'image_fallback' => 'b2369bc411c28a3937670a354e940c53e82ceff4.png'],
        'ad683e1b8c66d80d82dee0be969390c79101f99c' => ['type' => 'orion_resource_booster_15', 'rarity' => 'epic', 'duration' => 7776000, 'price' => 1000000, 'image' => 'fc6cce13faa4fad61e19c82c271af7bdb730700e.png', 'image_fallback' => '50979ea83c59bbf563c4d76777a320546f99c926.png'],
        'f2224f2d466cfb0d84d62bd1ee47cbc7a06495c4' => ['type' => 'orion_resource_booster_20', 'rarity' => 'epic', 'duration' => 7776000, 'price' => 1260000, 'image' => '3713da6a3b9af96fa89ff74da8c577ecbec5bd11.png', 'image_fallback' => 'd642fee358184ec5f843f2bb549fb2f8f1851e9e.png'],
        'a61a7daa1caf2ab059bfb6706a950f45516eb14b' => ['type' => 'orion_resource_booster_25', 'rarity' => 'epic', 'duration' => 7776000, 'price' => 1500000, 'image' => '66d31cdf33846389e87af4cbfbe0aaaff5107ae5.png', 'image_fallback' => 'aea6c3dc62cdfa0f013e17efb839417cea2ad32a.png'],
        'cfb2150bb9f4a2d3777566024cef986192548b8a' => ['type' => 'orion_resource_booster_20', 'rarity' => 'rare', 'duration' => 2592000, 'price' => 525000, 'image' => '88bc3e2cc5718fd52ed2589629174883f88f8338.png', 'image_fallback' => '1c6d154313f3eeb38fbfe2f258cf46623a1807d1.png'],
        '735defcb910c1f5572752b82175275c4bf4f1392' => ['type' => 'orion_resource_booster_25', 'rarity' => 'rare', 'duration' => 2592000, 'price' => 650000, 'image' => '5b9b502486a22727efe6a47650396c06f8726017.png', 'image_fallback' => '7d742c6dbe28386081a3a84bc635837966f1e361.png'],
        '1a62291c1905656f7f6b40f9cdd61233ea2e1263' => ['type' => 'orion_resource_booster_30', 'rarity' => 'rare', 'duration' => 2592000, 'price' => 700000, 'image' => '65b3bd0d99f8229c2f711cd2552a0a0304e139b0.png', 'image_fallback' => '8319d87faa7cbf5095d5b742e8e0dd82f7318715.png'],
        'e6ec4a0cebbdc5f4f87ca3c7128321463bed3ad9' => ['type' => 'orion_resource_booster_30', 'rarity' => 'uncommon', 'duration' => 604800, 'price' => 200000, 'image' => '0d9253e3f5817d3687c6d112f0b6a9f1a5e82f58.png', 'image_fallback' => 'f075da454ca701ba3a91cb256b138d2596b65708.png'],
        '156914b29ee9515167f16695816ab7bcdc96003a' => ['type' => 'orion_resource_booster_35', 'rarity' => 'uncommon', 'duration' => 604800, 'price' => 230000, 'image' => '6437f6507108d3d0aa32c5a535c3d5158167a9c3.png', 'image_fallback' => 'f72d4804bafcaa946990e761f05e7f2fe7513d34.png'],
        '41400eec82b57cc49093beb73c06d52f3d50fd5e' => ['type' => 'orion_resource_booster_40', 'rarity' => 'uncommon', 'duration' => 604800, 'price' => 255000, 'image' => 'ac499763ddfbf562b42449468fea6176ec94020f.png', 'image_fallback' => 'ba2dbecbe357b6238590bece145f7d9a2fc53268.png'],
        'eff17a587e878ad041252ab5f3d9dd42ceb1a6a8' => ['type' => 'orion_resource_booster_30', 'rarity' => 'epic', 'duration' => 7776000, 'price' => 1700000, 'image' => 'dfb78394c99f6fcf4732c963b415610b3b3419fb.png', 'image_fallback' => 'fff56e5ee1eaf864c51d5472c3b7190561922351.png'],
        '565ffabb53cfae3ea871cffcf21485bb934133a9' => ['type' => 'orion_resource_booster_35', 'rarity' => 'epic', 'duration' => 7776000, 'price' => 1900000, 'image' => '2bee88ecba3803a42aaca9e420cccc407dd4b471.png', 'image_fallback' => '1bce53a7acb3177f9846733d3837468b2652806d.png'],
        '82b6e0d499d02b71043df343f5838102de80d658' => ['type' => 'orion_resource_booster_40', 'rarity' => 'epic', 'duration' => 7776000, 'price' => 2000000, 'image' => '8a4d020c142d5fcfc587ce1bbad2629ebe60b7ff.png', 'image_fallback' => 'a101c943c51c8a1f163923a8c596b698c188432f.png'],
        '88cf86f894a50737180027dc9947e4dedd25ef59' => ['type' => 'orion_resource_booster_35', 'rarity' => 'rare', 'duration' => 2592000, 'price' => 800000, 'image' => '1f323dd3ab275e9c585616204ae3eeae36825b0e.png', 'image_fallback' => '051d9407975892f777c5292e02388d68fce2b24e.png'],
        '96e77704a86ccf5c350ce4a7c77892f747722c50' => ['type' => 'orion_resource_booster_40', 'rarity' => 'rare', 'duration' => 2592000, 'price' => 900000, 'image' => '1c72097c741ef3bb17649cedd415dcaf375792ab.png', 'image_fallback' => '99ac950e37c1cd8ea734cc10adfe38d0cee117f4.png'],
        'c5dc71332fed4ea93da472d9198ee86e82a797bb' => ['type' => 'orion_ship_booster_10', 'rarity' => 'rare', 'duration' => 2592000, 'price' => 145000, 'image' => '83af03cc3aa7450179d6e2a3605a5acb2f8e5ae6.png', 'image_fallback' => 'ced39443a7378bb0d739d7010bc0b76434372a0c.png'],
        '9a0fb01706ccb246dab6b25362578fd924b51782' => ['type' => 'orion_ship_booster_10', 'rarity' => 'uncommon', 'duration' => 604800, 'price' => 37500, 'image' => '825e12e681be78dfdae1a223a1dea7d16bafe948.png', 'image_fallback' => '6f009335f8638651fae9b0c64b6cba96a436e14b.png'],
        '8c6f68f73d920abd2f703bcbd8308ba218b29f83' => ['type' => 'orion_ship_booster_15', 'rarity' => 'uncommon', 'duration' => 604800, 'price' => 57500, 'image' => '7e28880ae62ef2a38ffe7a37ecc045e24ee6035f.png', 'image_fallback' => '77d5870dd631947e09ed837f1208b795436d26c5.png'],
        'd30aab6e0ed73ba18b3819be4408b214254d0973' => ['type' => 'orion_ship_booster_20', 'rarity' => 'uncommon', 'duration' => 604800, 'price' => 72500, 'image' => '3a8a2ecc6f68ba6890d9b33b23f9a68fb6fbb767.png', 'image_fallback' => '01e95016b312c27e9a197b1d42234888fcdac155.png'],
        'dc0dd958dfaee4a609e93e0fbda17be509984c3b' => ['type' => 'orion_ship_booster_10', 'rarity' => 'epic', 'duration' => 7776000, 'price' => 350000, 'image' => 'd33926e2db26ca16a894bb5043fd7fb2a23fde4d.png', 'image_fallback' => 'b2c98f1dc9b6e2e94434b4ac09d4a3a1c1c160ff.png'],
        '2ee86a0566be1d7e79e2304dd623055330f58ffe' => ['type' => 'orion_ship_booster_15', 'rarity' => 'epic', 'duration' => 7776000, 'price' => 500000, 'image' => '2724127370bb085c3714e28ee929e5cbfdfbe075.png', 'image_fallback' => '5576a89fbb6cd16ce7644b7345c347b6fbf8b223.png'],
        '6cee682c873f6fe65f9f0f85a92ac47d6afa3152' => ['type' => 'orion_ship_booster_20', 'rarity' => 'epic', 'duration' => 7776000, 'price' => 630000, 'image' => '5c4bc011216429b0da1dc2a609fcbfaaa3d70e73.png', 'image_fallback' => 'f53e7d790f2872aeaab1095a88b9afa6a9f11e05.png'],
        'eddf9f1343b74a05bcb9e2ed6b38bfe48604dcd3' => ['type' => 'orion_ship_booster_15', 'rarity' => 'rare', 'duration' => 2592000, 'price' => 200000, 'image' => '805251f65001bce02225c845682d3623e4d75c0e.png', 'image_fallback' => '13add2590255157d9d5c64bd38f8db929a740e84.png'],
        'f8779c1e988220ac98e9cd359550ac6cca3ecb0e' => ['type' => 'orion_ship_booster_20', 'rarity' => 'rare', 'duration' => 2592000, 'price' => 262500, 'image' => 'f661aa91d3219f8bff3ab3a71b92d6b07d7a1332.png', 'image_fallback' => '2fadfa376ebaf1374912e5193e5a267bf0350c59.png'],
        '2721e6fbb93ab0122c52a2ce659198089f47f981' => ['type' => 'orion_ship_booster_25', 'rarity' => 'rare', 'duration' => 2592000, 'price' => 325000, 'image' => 'c8b5f6344f85466b971c0f7b96d9004568ade4a9.png', 'image_fallback' => '6e1f7e50e4e21fd4de29c9aa8063585a3e5fe77a.png'],
        '1f52f43da8b05a6b0817eb041d7ab27ebb1d50dd' => ['type' => 'orion_ship_booster_25', 'rarity' => 'uncommon', 'duration' => 604800, 'price' => 90000, 'image' => 'f8429b03392793caeaef7fb6593ab776ba2cf332.png', 'image_fallback' => 'e15dc88bb05c2493b0aa0d5416baf6a4a4ad763e.png'],
        '14f8ba2c8671a1d4f9a72bff1f8ac71638ffbee9' => ['type' => 'orion_ship_booster_30', 'rarity' => 'uncommon', 'duration' => 604800, 'price' => 100000, 'image' => '96920872ea4b9f006e7c3f45cadf8768a42f8ffa.png', 'image_fallback' => 'a5932ea14f6305b5d44fc2956a8ab039467aa9cf.png'],
        '1f65da08a4e190624ebb20e5799739a125e6b3c3' => ['type' => 'orion_ship_booster_35', 'rarity' => 'uncommon', 'duration' => 604800, 'price' => 115000, 'image' => 'b6db06fb73b338a97e5172b217ed117411f9e374.png', 'image_fallback' => '19a3f0279b2ba57bf8fbc2bd0b6243c5670d1c25.png'],
        'db9b9dc38c3718573a7d889d8ce8c3cff976694e' => ['type' => 'orion_ship_booster_25', 'rarity' => 'epic', 'duration' => 7776000, 'price' => 750000, 'image' => '92b8748e62ce421cd63ab91e51bb6c868e4200ee.png', 'image_fallback' => '7bb55d1e9d59fbb823bbecf3ce140cda4376f1ba.png'],
        '5d03312ee633724a743f1c0115565db824f70d62' => ['type' => 'orion_ship_booster_30', 'rarity' => 'epic', 'duration' => 7776000, 'price' => 850000, 'image' => '249ab77a548f9cb615ca079ffb38a034e6415ced.png', 'image_fallback' => '7444ccac9907411558004331149b73759f21e50a.png'],
        '305d6c1b27b97c834dd7253f36ab95a76d440446' => ['type' => 'orion_ship_booster_35', 'rarity' => 'epic', 'duration' => 7776000, 'price' => 950000, 'image' => 'e2bc998c87b710ace9d020b93bf9455930c38cf3.png', 'image_fallback' => '5f922f00ceaae21149b8dc0938be1d88bfde28f9.png'],
        '79a16dd7c1b7de6192a516c901dffce5643bc4e9' => ['type' => 'orion_ship_booster_30', 'rarity' => 'rare', 'duration' => 2592000, 'price' => 350000, 'image' => '83c0493576c328a09db92c6ba5806cd4be149eeb.png', 'image_fallback' => '48e3336ae2acc3e07471cf7120af60faf5ebbf03.png'],
        '13844da62df93cd6b308da8315883c3921a98ce8' => ['type' => 'orion_ship_booster_35', 'rarity' => 'rare', 'duration' => 2592000, 'price' => 400000, 'image' => '54764a25c6db1fd3ac1ce44250816b66e150997a.png', 'image_fallback' => '0e7919a79f1b6a76b738dc932ebbe6652cd57eb9.png'],
        'e3f29e479c8ce90001dd08f56b6cca9106b89e15' => ['type' => 'orion_ship_booster_40', 'rarity' => 'rare', 'duration' => 2592000, 'price' => 450000, 'image' => 'c657a528baa60de6519dacf76bb53c10231586c9.png', 'image_fallback' => 'ef00720b16986765f5d8ed3948c0722b5b4df5b4.png'],
        '569094f1bbbebcef2ce034f13980836d36cecc46' => ['type' => 'orion_ship_booster_40', 'rarity' => 'uncommon', 'duration' => 604800, 'price' => 127500, 'image' => '3f1e17a6c09c61947e3baa50a8556431f8c0d64c.png', 'image_fallback' => '1199a7c6d779bfbe3670dd11de09eeabe2e5337e.png'],
        '51326ee0ccf9bc273b8a4eb50f8edd3e6d18e6eb' => ['type' => 'orion_ship_booster_40', 'rarity' => 'epic', 'duration' => 7776000, 'price' => 1000000, 'image' => '2a588c1f2fd1d035fcee49e561c69ee2e281e604.png', 'image_fallback' => 'bc01414bbed40fdf821dac033b6c49b71dba0037.png'],
    ];
}
