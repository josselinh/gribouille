<?php

namespace Database\Seeders;

use App\Enums\InterfaceLocale;
use App\Enums\Locale;
use App\Enums\Visibility;

/**
 * The English-speaking community, seeded first. Chloé is bilingual: she also writes French groups
 * (FrenchCommunitySeeder). "Board games" and "Quiz league" are open to their members only, who join in
 * CommunityActivitySeeder; "Secret Santa ideas" is private and shared there too. Noah adds his private "My drafts",
 * with fewer words than Skribbl.io needs, to Jack's public "Party night", whose other viewers do not see it.
 */
class EnglishCommunitySeeder extends CommunitySeeder
{
    protected function language(): Locale
    {
        return Locale::En;
    }

    protected function users(): array
    {
        return [
            'emma' => ['name' => 'Emma Johnson', 'locale' => InterfaceLocale::En],
            'oliver' => ['name' => 'Oliver Smith', 'locale' => InterfaceLocale::En],
            'sophia' => ['name' => 'Sophia Brown', 'locale' => InterfaceLocale::En],
            'jack' => ['name' => 'Jack Wilson', 'locale' => InterfaceLocale::En],
            'amelia' => ['name' => 'Amelia Taylor', 'locale' => InterfaceLocale::En],
            'noah' => ['name' => 'Noah Davis', 'locale' => InterfaceLocale::En],
            'chloe' => ['name' => 'Chloé Tremblay', 'locale' => InterfaceLocale::Fr],
        ];
    }

    protected function wordGroups(): array
    {
        return [
            'Farm animals' => [
                'author' => 'emma', 'visibility' => Visibility::Public, 'open' => true, 'days_ago' => 3, 'favorites' => 5,
                'words' => ['cow', 'pig', 'chicken', 'sheep', 'goat', 'horse', 'donkey', 'duck', 'goose', 'turkey', 'rabbit', 'rooster', 'calf', 'lamb', 'chick', 'bull', 'sheepdog', 'barn cat'],
                'contributions' => ['oliver' => ['llama', 'alpaca']],
            ],
            'Ocean life' => [
                'author' => 'emma', 'visibility' => Visibility::Public, 'open' => true, 'days_ago' => 14, 'favorites' => 4,
                'words' => ['shark', 'whale', 'dolphin', 'octopus', 'jellyfish', 'starfish', 'seahorse', 'crab', 'lobster', 'turtle', 'clownfish', 'squid', 'stingray', 'seal', 'coral', 'shrimp', 'oyster', 'walrus', 'orca', 'pufferfish'],
                'contributions' => ['noah' => ['anglerfish', 'narwhal']],
            ],
            'Christmas' => [
                'author' => 'emma', 'visibility' => Visibility::Public, 'open' => false, 'days_ago' => 40, 'favorites' => 2,
                'words' => ['Santa Claus', 'reindeer', 'snowman', 'Christmas tree', 'stocking', 'candy cane', 'gingerbread man', 'sleigh', 'elf', 'mistletoe', 'present', 'wreath', 'chimney', 'ornament', 'snowflake', 'fireplace', 'carol', 'eggnog'],
                'contributions' => ['amelia' => ['nutcracker']],
            ],
            'Jobs' => [
                'author' => 'oliver', 'visibility' => Visibility::Public, 'open' => true, 'days_ago' => 1, 'favorites' => 5,
                'words' => ['firefighter', 'police officer', 'doctor', 'nurse', 'baker', 'mail carrier', 'astronaut', 'pilot', 'chef', 'teacher', 'vet', 'plumber', 'electrician', 'gardener', 'hairdresser', 'dentist', 'farmer', 'painter', 'photographer', 'singer', 'dancer', 'architect', 'judge', 'waiter', 'lifeguard', 'scientist'],
                'contributions' => ['sophia' => ['librarian'], 'jack' => ['zookeeper']],
            ],
            'Sports' => [
                'author' => 'oliver', 'visibility' => Visibility::Public, 'open' => true, 'days_ago' => 25, 'favorites' => 3,
                'words' => ['soccer', 'tennis', 'basketball', 'rugby', 'swimming', 'skiing', 'judo', 'climbing', 'surfing', 'cycling', 'golf', 'boxing', 'baseball', 'cricket', 'ice hockey', 'volleyball', 'archery', 'fencing', 'bowling', 'skateboarding'],
            ],
            'Fruits and vegetables' => [
                'author' => 'sophia', 'visibility' => Visibility::Public, 'open' => true, 'days_ago' => 6, 'favorites' => 3,
                'words' => ['apple', 'banana', 'strawberry', 'cherry', 'pineapple', 'watermelon', 'lemon', 'orange', 'pear', 'grapes', 'kiwi', 'mango', 'carrot', 'tomato', 'cucumber', 'broccoli', 'mushroom', 'potato', 'onion', 'pumpkin', 'avocado', 'corn', 'peas', 'lettuce'],
            ],
            'Sweet treats' => [
                'author' => 'sophia', 'visibility' => Visibility::Public, 'open' => false, 'days_ago' => 50, 'favorites' => 1,
                'words' => ['cupcake', 'brownie', 'cheesecake', 'apple pie', 'ice cream', 'doughnut', 'cookie', 'pancake', 'waffle', 'muffin', 'lollipop', 'marshmallow', 'chocolate bar', 'milkshake', 'jelly', 'trifle', 'scone', 'cotton candy'],
            ],
            'Breakfast' => [
                'author' => 'sophia', 'visibility' => Visibility::Public, 'open' => true, 'days_ago' => 9, 'favorites' => 2,
                'words' => ['toast', 'cereal', 'boiled egg', 'bacon', 'pancakes', 'orange juice', 'coffee', 'croissant', 'porridge', 'yogurt', 'jam', 'butter', 'sausage', 'hash brown', 'muffin', 'tea', 'bagel'],
            ],
            'Idioms' => [
                'author' => 'sophia', 'visibility' => Visibility::Public, 'open' => false, 'days_ago' => 7, 'favorites' => 3,
                'words' => ['piece of cake', 'break a leg', 'raining cats and dogs', 'cold feet', 'spill the beans', 'under the weather', 'hit the sack', 'once in a blue moon', 'cost an arm and a leg', 'the elephant in the room', 'let the cat out of the bag', 'butterflies in my stomach'],
            ],
            'Movies' => [
                'author' => 'jack', 'visibility' => Visibility::Public, 'open' => true, 'days_ago' => 11, 'favorites' => 4,
                'words' => ['Titanic', 'Star Wars', 'Jurassic Park', 'The Lion King', 'Harry Potter', 'Frozen', 'Toy Story', 'Jaws', 'Shrek', 'Finding Nemo', 'Ghostbusters', 'Back to the Future', 'King Kong', 'Godzilla', 'E.T.', 'The Matrix', 'Batman', 'Spider-Man'],
                'contributions' => ['emma' => ['Up', 'Cars']],
            ],
            'Video games' => [
                'author' => 'jack', 'visibility' => Visibility::Public, 'open' => true, 'days_ago' => 30, 'favorites' => 2,
                'words' => ['controller', 'joystick', 'pixel', 'boss', 'extra life', 'game over', 'save point', 'level up', 'headset', 'arcade', 'high score', 'power-up', 'respawn', 'loot', 'speedrun', 'console', 'cheat code'],
            ],
            'Secret Santa ideas' => [
                'author' => 'jack', 'visibility' => Visibility::Private, 'open' => true, 'days_ago' => 5, 'favorites' => 0,
                'words' => ['scarf', 'socks', 'mug', 'candle', 'puzzle', 'board game', 'chocolate', 'notebook', 'plant', 'keychain', 'phone case', 'bath bomb'],
            ],
            'Household objects' => [
                'author' => 'amelia', 'visibility' => Visibility::Public, 'open' => true, 'days_ago' => 8, 'favorites' => 2,
                'words' => ['sofa', 'lamp', 'fridge', 'vacuum cleaner', 'television', 'clock', 'mirror', 'umbrella', 'toothbrush', 'pillow', 'fork', 'saucepan', 'toaster', 'candle', 'rug', 'shelf', 'radiator', 'broom', 'soap', 'towel', 'coat hanger', 'tap', 'bathtub', 'drawer', 'stairs', 'window', 'key', 'bin', 'teapot', 'fan'],
            ],
            'Transport' => [
                'author' => 'amelia', 'visibility' => Visibility::Public, 'open' => true, 'days_ago' => 90, 'favorites' => 1,
                'words' => ['car', 'plane', 'train', 'boat', 'bike', 'motorbike', 'bus', 'subway', 'helicopter', 'rocket', 'scooter', 'tractor', 'truck', 'submarine', 'hot air balloon', 'tram', 'skateboard', 'taxi', 'ferry', 'canoe'],
            ],
            'Tricky words' => [
                'author' => 'amelia', 'visibility' => Visibility::Public, 'open' => true, 'days_ago' => 4, 'favorites' => 1,
                'words' => ['photosynthesis', 'procrastination', 'gravity', 'echo', 'nostalgia', 'jealousy', 'democracy', 'time travel', 'silence', 'imagination', 'wifi', 'algorithm', 'inflation', 'irony', 'deja vu'],
            ],
            'Landmarks' => [
                'author' => 'noah', 'visibility' => Visibility::Public, 'open' => true, 'days_ago' => 16, 'favorites' => 4,
                'words' => ['Eiffel Tower', 'pyramids', 'Big Ben', 'Statue of Liberty', 'Colosseum', 'Great Wall of China', 'Taj Mahal', 'Leaning Tower of Pisa', 'Stonehenge', 'Sphinx', 'Golden Gate Bridge', 'Sydney Opera House', 'Mount Rushmore', 'Machu Picchu', 'Christ the Redeemer', 'Niagara Falls'],
            ],
            'Fantasy' => [
                'author' => 'noah', 'visibility' => Visibility::Public, 'open' => true, 'days_ago' => 22, 'favorites' => 5,
                'words' => ['dragon', 'mermaid', 'unicorn', 'witch', 'fairy', 'ogre', 'knight', 'princess', 'castle', 'magic wand', 'wizard', 'giant', 'werewolf', 'vampire', 'ghost', 'troll', 'goblin', 'genie', 'flying carpet', 'potion', 'spell book', 'crown', 'phoenix', 'centaur'],
            ],
            'Board games' => [
                'author' => 'noah', 'visibility' => Visibility::Public, 'open' => true, 'members_only' => true, 'days_ago' => 12, 'favorites' => 1,
                'words' => ['chess', 'checkers', 'dice', 'playing cards', 'dominoes', 'jigsaw puzzle', 'backgammon', 'hourglass', 'pawn', 'spinner', 'token', 'scorecard', 'card shuffle', 'checkmate'],
            ],
            'My drafts' => [
                'author' => 'noah', 'visibility' => Visibility::Private, 'open' => false, 'days_ago' => 2, 'favorites' => 0,
                'words' => ['robot', 'volcano', 'sandcastle', 'rainbow'],
            ],
            'Winter' => [
                'author' => 'chloe', 'visibility' => Visibility::Public, 'open' => true, 'days_ago' => 19, 'favorites' => 3,
                'words' => ['snow', 'ice', 'igloo', 'sled', 'snowboard', 'mittens', 'scarf', 'hot chocolate', 'snowball', 'icicle', 'penguin', 'polar bear', 'blizzard', 'ski lift', 'toboggan'],
            ],
        ];
    }

    protected function groupCollections(): array
    {
        return [
            'Family game night' => [
                'author' => 'emma', 'visibility' => Visibility::Public, 'open' => true, 'days_ago' => 2, 'favorites' => 5,
                'groups' => ['Farm animals', 'Ocean life', 'Fruits and vegetables', 'Jobs', 'Transport'],
                'contributions' => ['oliver' => ['Sports'], 'noah' => ['Fantasy']],
            ],
            'Holiday season' => [
                'author' => 'emma', 'visibility' => Visibility::Public, 'open' => false, 'days_ago' => 30, 'favorites' => 3,
                'groups' => ['Christmas', 'Sweet treats'],
                'contributions' => ['chloe' => ['Winter']],
            ],
            'Foodies' => [
                'author' => 'sophia', 'visibility' => Visibility::Public, 'open' => false, 'days_ago' => 10, 'favorites' => 2,
                'groups' => ['Fruits and vegetables', 'Sweet treats', 'Breakfast'],
            ],
            'Party night' => [
                'author' => 'jack', 'visibility' => Visibility::Public, 'open' => true, 'days_ago' => 1, 'favorites' => 4,
                'groups' => ['Movies', 'Video games', 'Idioms', 'Household objects', 'Jobs'],
                'contributions' => ['amelia' => ['Tricky words'], 'noah' => ['My drafts']],
            ],
            'Around the world' => [
                'author' => 'noah', 'visibility' => Visibility::Public, 'open' => false, 'days_ago' => 35, 'favorites' => 1,
                'groups' => ['Landmarks', 'Transport', 'Winter'],
            ],
            'Quiz league' => [
                'author' => 'oliver', 'visibility' => Visibility::Public, 'open' => true, 'members_only' => true, 'days_ago' => 6, 'favorites' => 2,
                'groups' => ['Landmarks', 'Movies', 'Tricky words'],
            ],
            'Drafts' => [
                'author' => 'noah', 'visibility' => Visibility::Private, 'open' => false, 'days_ago' => 1, 'favorites' => 0,
                'groups' => ['My drafts', 'Board games'],
            ],
        ];
    }
}
