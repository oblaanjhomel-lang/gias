<?php

namespace Database\Seeders;

/**
 * Demo data for Module 5R: each program's skills and a multiple-choice question bank.
 * A question is [prompt, correct answer, wrong 1, wrong 2, wrong 3]; the seeder shuffles the
 * option order. Programs with the same curriculum share a family; teacher-education programs
 * combine the shared "teaching" skills with one subject skill.
 */
final class DemoAssessmentBank
{
    /** Program code → families whose skills (and questions) it uses. */
    public const PROGRAMS = [
        'BSIT' => ['it'],
        'BSIS' => ['it'],
        'BSMB' => ['marine'],
        'BSFAS' => ['marine'],
        'BSFT' => ['food'],
        'BSAF' => ['agroforestry'],
        'BACOMM' => ['communication'],
        'BSEDSCI' => ['teaching', 'science'],
        'BSEDENG' => ['teaching', 'english'],
        'BSEDMATH' => ['teaching', 'math'],
        'BTLED' => ['teaching', 'tle'],
        'BPED' => ['teaching', 'pe'],
        'BSTM' => ['tourism'],
        'BSENTREP' => ['entrepreneurship'],
        'BSENTREPSPA' => ['entrepreneurship'],
        'BSDRM' => ['drrm'],
        'BSSW' => ['social_work'],
        'BPA' => ['public_admin'],
        'BPASPA' => ['public_admin'],
        'BSCRIM' => ['criminology'],
    ];

    /** Skills tests with a time limit (minutes); the others are untimed. */
    public const TIME_LIMITS = ['BSIT' => 45, 'BSIS' => 45];

    public const FAMILIES = [
        'it' => [
            'Web development (PHP/Laravel)' => [
                ['In Laravel, which file usually defines the routes of a JSON API?', 'routes/api.php', 'config/app.php', 'public/index.php', '.env'],
                ['Which HTTP method is normally used to update an existing record in a REST API?', 'PUT or PATCH', 'GET', 'OPTIONS', 'HEAD'],
            ],
            'Frontend (Vue/React)' => [
                ['In Vue 3, which directive renders a list from an array?', 'v-for', 'v-if', 'v-model', 'v-show'],
                ['What do a component’s props carry?', 'Data passed in from the parent component', 'Global CSS styles', 'Server-side session data', 'The database schema'],
            ],
            'Database & SQL' => [
                ['Which SQL clause filters rows before grouping?', 'WHERE', 'HAVING', 'ORDER BY', 'LIMIT'],
                ['A column that uniquely identifies each row in a table is called a…', 'Primary key', 'Foreign key', 'Index hint', 'View'],
            ],
            'Networking' => [
                ['Which device forwards packets between different networks?', 'Router', 'Hub', 'Repeater', 'Patch panel'],
                ['What is the subnet mask of a /24 network?', '255.255.255.0', '255.255.0.0', '255.0.0.0', '255.255.255.255'],
            ],
            'Technical support' => [
                ['A user cannot print. What should you check first?', 'Whether the printer is on, connected and showing no error', 'Reinstall the operating system', 'Replace the motherboard', 'Format the hard drive'],
                ['Why log every support ticket and its fix?', 'So recurring problems and their solutions can be tracked', 'To slow down users’ requests', 'Because logs speed up the network', 'It is only needed for hardware purchases'],
            ],
            'Hardware troubleshooting' => [
                ['A PC beeps and shows nothing on screen at start-up. A likely first check is…', 'Reseat the RAM modules', 'Update the web browser', 'Change the desktop wallpaper', 'Clear the browser cache'],
                ['Which item protects components from static electricity while you work inside a PC?', 'An anti-static wrist strap', 'A crimping tool', 'A cable tester', 'A label printer'],
            ],
            'GIS & mapping' => [
                ['Which coordinate system do GPS devices commonly use?', 'WGS 84 (EPSG:4326)', 'Screen pixel coordinates', 'Spreadsheet cell references', 'ISBN numbers'],
                ['In GIS, a road network is best stored as…', 'Line (vector) features', 'Point features only', 'A single raster photo', 'A plain text list'],
            ],
            'Data analysis' => [
                ['Which measure is least affected by extreme values?', 'Median', 'Mean', 'Range', 'Sum'],
                ['Which chart best shows a trend over months?', 'Line chart', 'Pie chart', 'Word cloud', 'Organizational chart'],
            ],
            'Graphic & UI design' => [
                ['Why is enough colour contrast between text and background important?', 'So the text stays readable for everyone', 'It makes files smaller', 'It speeds up the server', 'It is only decorative'],
                ['A wireframe is…', 'A simple layout sketch of a screen before visual design', 'The final printed poster', 'A database backup', 'A type of network cable'],
            ],
            'Mobile development' => [
                ['Which language is officially recommended for new Android apps?', 'Kotlin', 'COBOL', 'Pascal', 'Visual Basic 6'],
                ['Why test a mobile app on different screen sizes?', 'Layouts can break or overflow on some devices', 'Larger screens need more RAM', 'App stores accept only one size', 'It reduces battery use'],
            ],
            'Cybersecurity basics' => [
                ['Which is the strongest password practice?', 'A long unique passphrase plus multi-factor authentication', 'One password reused everywhere', 'Your birthday', 'A password written on the monitor'],
                ['An email asks you to “verify your account” through a link to a look-alike site. This is…', 'Phishing', 'Load balancing', 'Defragmentation', 'Caching'],
            ],
            'Technical writing' => [
                ['Step-by-step instructions in a user manual should use…', 'Numbered steps in the order they are done', 'One long paragraph', 'Screenshots without any text', 'Jargon to sound expert'],
                ['Who should you consider first when writing documentation?', 'The intended reader and what they need to do', 'The page count', 'The font colour', 'The writer’s preferences'],
            ],
        ],

        'marine' => [
            'Water quality testing' => [
                ['Which instrument measures dissolved oxygen in water?', 'A DO meter', 'A barometer', 'An anemometer', 'A hygrometer'],
                ['A pH of 8.2 in seawater means the water is…', 'Slightly basic (alkaline)', 'Strongly acidic', 'Exactly neutral', 'Impossible to measure'],
                ['Why are water samples kept cool and tested quickly?', 'So their properties don’t change before analysis', 'To make them heavier', 'To remove the salt', 'Because labs only open at night'],
            ],
            'Field sampling' => [
                ['A quadrat is used to…', 'Sample organisms in a fixed area', 'Measure wind speed', 'Weigh fish', 'Record tides'],
                ['Why label every sample with site, date and time?', 'So results can be traced and compared', 'It is only decoration', 'To make the bag waterproof', 'Labs reject blank bottles for no reason'],
                ['Random sampling helps to…', 'Reduce bias in the results', 'Guarantee the largest catch', 'Avoid writing field notes', 'Skip quality control'],
            ],
            'Aquaculture practices' => [
                ['Overfeeding fish in a pond mainly causes…', 'Poor water quality from decaying feed', 'Faster growth with no side effects', 'Clearer water', 'Higher salinity'],
                ['Stocking density refers to…', 'The number of fish per unit of water area or volume', 'The weight of feed per bag', 'The depth of the pond', 'The price per kilogram'],
                ['Which practice helps prevent disease outbreaks in fish farms?', 'Quarantining new stock before mixing', 'Mixing all stocks immediately', 'Never changing the water', 'Doubling feed rations'],
            ],
            'Marine species identification' => [
                ['Seagrass differs from seaweed because seagrass…', 'Is a flowering plant with roots', 'Is an animal', 'Has no chlorophyll', 'Lives only in fresh water'],
                ['Which feature helps tell coral species apart?', 'The shape and structure of the colony and its corallites', 'The colour of the water above it', 'The time of day', 'The boat used to reach it'],
            ],
            'Fisheries data recording' => [
                ['In fisheries, CPUE means…', 'Catch per unit effort', 'Coastal patrol unit estimate', 'Cold processing unit efficiency', 'Coral population under evaluation'],
                ['Field data sheets should be…', 'Filled in on site, complete and legible', 'Rewritten from memory days later', 'Left blank when unsure', 'Kept on loose scraps of paper'],
            ],
            'Coastal resource management' => [
                ['A marine protected area (MPA) mainly aims to…', 'Let fish stocks and habitats recover', 'Increase commercial fishing inside it', 'Make room for ports', 'Store fishing gear'],
                ['Mangroves protect coasts by…', 'Reducing wave energy and erosion', 'Raising sea temperature', 'Blocking rainfall', 'Making rivers saltier'],
            ],
        ],

        'food' => [
            'Food safety & sanitation' => [
                ['The temperature “danger zone” where bacteria grow fastest is about…', '5 °C to 60 °C', 'Below −18 °C', 'Above 100 °C', 'Exactly 0 °C'],
                ['Which handwashing practice is correct for food handlers?', 'Soap and water for at least 20 seconds before handling food', 'A quick rinse with water only', 'Wiping hands on an apron', 'Washing only at the end of the shift'],
                ['Cross-contamination is best prevented by…', 'Keeping raw and ready-to-eat foods and tools separate', 'Using one cutting board for everything', 'Storing raw meat above salads', 'Skipping cleaning between tasks'],
            ],
            'HACCP' => [
                ['In HACCP, a CCP is…', 'A step where control is essential to prevent a food safety hazard', 'A cleaning chemical', 'A customer complaint', 'A packaging label'],
                ['The first HACCP principle is to…', 'Conduct a hazard analysis', 'Print the labels', 'Hire more staff', 'Set the selling price'],
                ['A critical limit is…', 'The maximum or minimum value that must be met at a CCP', 'The total number of employees', 'The shelf price ceiling', 'The warehouse capacity'],
            ],
            'Quality assurance' => [
                ['Quality assurance focuses on…', 'Preventing defects through planned processes', 'Only inspecting finished goods', 'Advertising the product', 'Cutting wages'],
                ['Why keep batch records?', 'To trace a product back if a problem is found', 'To decorate the office', 'To raise the price', 'They aren’t needed'],
                ['A sensory evaluation panel judges…', 'Taste, smell, texture and appearance', 'Machine speed', 'Electricity cost', 'Delivery routes'],
            ],
            'Food processing' => [
                ['Pasteurization mainly aims to…', 'Kill harmful microorganisms with controlled heat', 'Add flavour', 'Freeze the product', 'Remove all water'],
                ['Water activity (aw) affects shelf life because…', 'Less available water slows microbial growth', 'It only changes the colour', 'It adds protein', 'It has no effect'],
            ],
            'Laboratory analysis' => [
                ['Moisture content of a food sample is often measured by…', 'Oven-drying and weighing before and after', 'Smelling it', 'Counting its pieces', 'Freezing it'],
                ['Why run a blank in a lab test?', 'To correct for background readings from reagents and equipment', 'To save reagents', 'To speed up the test', 'Blanks are only for practice'],
            ],
            'Product development' => [
                ['New food product development usually starts by…', 'Identifying a consumer need or market opportunity', 'Printing packaging', 'Building a factory', 'Launching ads'],
                ['A shelf-life study determines…', 'How long the product stays safe and acceptable', 'The selling price', 'The number of shelves in a store', 'The factory floor area'],
            ],
        ],

        'agroforestry' => [
            'Nursery management' => [
                ['Hardening off seedlings means…', 'Gradually exposing them to outdoor conditions before planting', 'Watering them with hot water', 'Cutting all their roots', 'Keeping them in darkness'],
                ['A good potting medium for seedlings should be…', 'Well-drained and free of pests', 'Pure clay that holds water', 'Salty sand', 'Plastic pellets'],
                ['Why label seedling batches with species and sowing date?', 'To track growth and plan out-planting', 'Labels speed up germination', 'It is only a tax requirement', 'It keeps birds away'],
            ],
            'Crop production' => [
                ['Crop rotation helps to…', 'Break pest cycles and keep the soil fertile', 'Increase pests', 'Use more pesticide', 'Stop all weeds forever'],
                ['Which nutrient mainly drives leafy green growth?', 'Nitrogen', 'Calcium', 'Sulfur', 'Iron'],
                ['Intercropping means…', 'Growing two or more crops together in the same field', 'Growing only one crop', 'Leaving the field bare', 'Harvesting at night'],
            ],
            'Soil management' => [
                ['Contour farming on slopes reduces…', 'Soil erosion', 'Sunlight', 'Rainfall', 'Seed cost'],
                ['Organic matter improves soil by…', 'Holding more water and supplying nutrients', 'Making soil sterile', 'Raising salinity', 'Compacting it'],
                ['A soil test before fertilizing helps you…', 'Apply only the nutrients the soil lacks', 'Change the soil colour', 'Kill earthworms', 'Measure rainfall'],
            ],
            'Forest inventory' => [
                ['In forest inventory, DBH means…', 'Diameter at breast height', 'Depth below humus', 'Density of branch height', 'Distance between houses'],
                ['A sample plot in a forest inventory is used to…', 'Estimate tree numbers and volume for a larger area', 'Store tools', 'Plant ornamental flowers', 'Set property taxes'],
            ],
            'Farm records' => [
                ['Why keep records of farm inputs and yields?', 'To compute costs and income and make better decisions', 'Only to show visitors', 'Records aren’t useful on farms', 'To increase rainfall'],
                ['Gross margin per hectare equals…', 'Income minus variable costs, per hectare', 'Land area times rainfall', 'Seeds planted per day', 'The tractor’s price'],
            ],
            'Agroforestry systems' => [
                ['An agroforestry system combines…', 'Trees with crops and/or livestock on the same land', 'Buildings and roads only', 'Fish ponds in deserts', 'Plastic greenhouses only'],
                ['Alley cropping grows crops…', 'Between rows of trees or hedgerows', 'Inside buildings', 'Only on rooftops', 'In water tanks'],
            ],
        ],

        'communication' => [
            'News writing' => [
                ['The inverted pyramid style puts…', 'The most important facts first', 'The conclusion first and the facts last', 'Only quotes', 'Background at the top'],
                ['A news lead should answer…', 'Who, what, when, where, why and how', 'Only the reporter’s opinion', 'The editor’s name', 'Next week’s weather'],
                ['Before publishing a quote, a reporter should…', 'Check it against notes or a recording', 'Rewrite it to sound better', 'Guess the speaker', 'Leave out the source'],
            ],
            'Public relations' => [
                ['A press release is mainly written for…', 'Journalists and media outlets', 'The payroll office', 'Machine operators', 'Tax auditors'],
                ['In a crisis, good PR practice is to…', 'Respond quickly, honestly and consistently', 'Stay silent for weeks', 'Blame the public', 'Delete all records'],
                ['Stakeholders in PR are…', 'Groups affected by or interested in the organization', 'Only the printers', 'Fonts and colours', 'Office furniture'],
            ],
            'Social media management' => [
                ['Engagement rate usually measures…', 'Interactions relative to reach or followers', 'Server uptime', 'Office attendance', 'Printer ink use'],
                ['A content calendar helps a team…', 'Plan and schedule posts consistently', 'Count holidays only', 'Track salaries', 'Store passwords'],
                ['When a post contains an error, best practice is to…', 'Correct it openly and note the correction', 'Ignore the comments', 'Argue with users', 'Post it again unchanged'],
            ],
            'Video production' => [
                ['The rule of thirds helps you…', 'Compose balanced, interesting shots', 'Reduce file size', 'Raise audio volume', 'Shorten interviews'],
                ['B-roll footage is…', 'Supporting footage that illustrates the main story', 'The final credits', 'The raw audio only', 'A broken camera'],
            ],
            'Graphic design' => [
                ['Which file format keeps a logo sharp at any size?', 'A vector format such as SVG', 'A small JPEG', 'A screenshot', 'A BMP thumbnail'],
                ['Visual hierarchy means…', 'Arranging elements so the most important is seen first', 'Using as many fonts as possible', 'Making everything the same size', 'Removing all white space'],
            ],
            'Media ethics' => [
                ['Publishing private information without consent may violate…', 'The Data Privacy Act of 2012', 'The Clean Air Act', 'The Fisheries Code', 'The Building Code'],
                ['Plagiarism in media means…', 'Using others’ work without credit', 'Interviewing many sources', 'Editing for length', 'Fact-checking a story'],
            ],
        ],

        'teaching' => [
            'Lesson planning' => [
                ['A learning objective should be…', 'Specific and measurable', 'Vague so it fits any lesson', 'Only about the teacher’s actions', 'Written after the lesson'],
                ['The motivation (engage) part of a lesson aims to…', 'Capture interest and connect to prior knowledge', 'Give the final exam', 'Collect fees', 'Dismiss the class'],
                ['Differentiated instruction means…', 'Adjusting teaching to learners’ different needs', 'Giving every learner the same task only', 'Teaching only the fastest learners', 'Skipping assessment'],
            ],
            'Classroom management' => [
                ['Classroom rules work best when they are…', 'Few, clear and applied consistently', 'Many and changed daily', 'Unwritten', 'Applied only to some learners'],
                ['Positive reinforcement means…', 'Rewarding desired behaviour so it happens more', 'Ignoring all behaviour', 'Punishing every mistake', 'Taking away breaks'],
                ['When a learner disrupts the class, a good first response is…', 'A calm, private reminder of expectations', 'Public humiliation', 'Sending the class home', 'Ignoring it all term'],
            ],
            'Assessment of learning' => [
                ['Formative assessment is mainly used to…', 'Check progress during learning and adjust teaching', 'Give final grades only', 'Rank schools', 'Replace teaching'],
                ['A rubric helps by…', 'Stating clear criteria and levels for scoring', 'Making grading random', 'Hiding expectations', 'Replacing feedback'],
            ],
            'Instructional materials' => [
                ['Good instructional materials should be…', 'Aligned with the learning objectives', 'Chosen only for their colours', 'As long as possible', 'Unrelated to the lesson'],
                ['Realia are…', 'Real objects used in teaching', 'Online quizzes only', 'The teacher’s salary records', 'Fire drills'],
            ],
            'Educational technology' => [
                ['Before using an online tool with learners, a teacher should check…', 'Accessibility, privacy and fit with the objective', 'Only its logo', 'Whether it has ads', 'Its stock price'],
                ['Blended learning combines…', 'Face-to-face and online learning', 'Two textbooks', 'Morning and afternoon sessions', 'Sports and music'],
            ],
        ],
        'science' => [
            'Science content knowledge' => [
                ['Photosynthesis converts light energy into…', 'Chemical energy stored in glucose', 'Sound energy', 'Nuclear energy', 'Wind energy'],
                ['The SI unit of force is the…', 'Newton', 'Joule', 'Watt', 'Pascal'],
                ['A controlled experiment changes…', 'Only one variable at a time', 'All variables at once', 'No variables', 'Only the results'],
            ],
        ],
        'english' => [
            'English language & literature' => [
                ['Which sentence is in the passive voice?', 'The poem was written by the student.', 'The student wrote the poem.', 'The student writes poems.', 'Write the poem now.'],
                ['A metaphor…', 'Compares two things without using “like” or “as”', 'Repeats initial consonant sounds', 'Exaggerates for effect', 'Imitates a sound'],
                ['The main idea of a paragraph is usually stated in the…', 'Topic sentence', 'Footnote', 'Bibliography', 'Title page'],
            ],
        ],
        'math' => [
            'Mathematics content knowledge' => [
                ['What is the slope of the line y = 3x + 2?', '3', '2', '5', '1/3'],
                ['The interior angles of a triangle add up to…', '180°', '90°', '270°', '360°'],
                ['If 2x + 5 = 17, then x =', '6', '11', '8', '4'],
            ],
        ],
        'tle' => [
            'Technology & livelihood skills' => [
                ['Before using a power tool, you should first…', 'Inspect it and wear the right protective equipment', 'Remove the guard', 'Use it with wet hands', 'Skip the manual'],
                ['In food preparation, “mise en place” means…', 'Preparing and arranging ingredients and tools before cooking', 'Serving dessert first', 'Cleaning only after service', 'Ordering supplies'],
                ['Basic product costing adds up…', 'Materials, labour and overhead', 'Only the selling price', 'Only advertising', 'Only transport'],
            ],
        ],
        'pe' => [
            'Sports & fitness instruction' => [
                ['A proper warm-up mainly helps to…', 'Prepare the body and lower the risk of injury', 'Replace the main workout', 'Build maximum strength instantly', 'Cool the muscles'],
                ['In exercise planning, FITT stands for…', 'Frequency, Intensity, Time, Type', 'Fast, Intense, Tough, Tiring', 'Food, Injury, Training, Team', 'Fitness, Interval, Tempo, Target'],
                ['Immediate first aid for a sprained ankle follows…', 'RICE: rest, ice, compression, elevation', 'Running it off', 'Applying heat at once', 'Massaging it hard'],
            ],
        ],

        'tourism' => [
            'Front office operations' => [
                ['Hotel check-in usually includes…', 'Verifying the reservation and the guest’s identification', 'Cleaning the room', 'Cooking breakfast', 'Repairing the elevator'],
                ['A “no-show” is a guest who…', 'Had a reservation but didn’t arrive', 'Arrived early', 'Extended the stay', 'Was upgraded'],
                ['Occupancy rate is computed as…', 'Rooms sold divided by rooms available', 'Guests times nights', 'Staff per room', 'Price divided by tax'],
            ],
            'Customer service' => [
                ['When a guest complains, the first step is to…', 'Listen fully and acknowledge the concern', 'Interrupt to explain the policy', 'Ignore them', 'Call security'],
                ['Service recovery means…', 'Fixing a service failure and restoring the guest’s satisfaction', 'Recovering lost luggage only', 'Ending the service', 'Raising the price'],
                ['Good telephone etiquette includes…', 'Greeting the caller and identifying yourself and the property', 'Letting it ring many times', 'Eating while talking', 'Hanging up without closing'],
            ],
            'Tour guiding' => [
                ['Before a tour, a guide should…', 'Check the itinerary, safety plan and headcount', 'Skip the briefing', 'Leave tourists on their own', 'Change the route without notice'],
                ['Responsible tourism encourages…', 'Respect for local culture and the environment', 'Taking coral as souvenirs', 'Feeding wild animals', 'Leaving litter'],
                ['A good tour commentary is…', 'Accurate, clear and suited to the group', 'As long as possible', 'Only jokes', 'In a language the group doesn’t speak'],
            ],
            'Food & beverage service' => [
                ['In plated table service, food is generally served from the guest’s…', 'Left side', 'Right side', 'Back only', 'Across the table'],
                ['In food storage, FIFO means…', 'First in, first out', 'Fast in, fast out', 'Fill in, fill out', 'Freshest items first'],
            ],
            'Event management' => [
                ['An event run sheet lists…', 'The timeline of activities and who is responsible', 'Only the guest menu', 'The venue’s tax records', 'The weather history'],
                ['A contingency plan prepares for…', 'Things that might go wrong, like rain or a power outage', 'Only ticket sales', 'Social media likes', 'Staff birthdays'],
            ],
            'Travel documentation' => [
                ['Which document does a Filipino need for international travel?', 'A valid passport', 'A barangay clearance only', 'A school ID only', 'A library card'],
                ['A tour voucher is…', 'A document confirming prepaid travel services', 'A personal diary', 'A boarding pass for pets', 'A hotel menu'],
            ],
        ],

        'entrepreneurship' => [
            'Bookkeeping' => [
                ['In double-entry bookkeeping, every transaction affects…', 'At least two accounts, with equal debits and credits', 'Only the cash account', 'Only the owner’s account', 'No accounts until year-end'],
                ['The basic accounting equation is…', 'Assets = Liabilities + Owner’s equity', 'Assets = Sales − Expenses', 'Income = Assets × Liabilities', 'Cash = Profit'],
                ['A receipt should be issued…', 'For every sale, as proof of the transaction', 'Only for large sales', 'Only when asked twice', 'At the end of the month'],
            ],
            'Sales & selling' => [
                ['A sales conversation usually starts by…', 'Understanding the customer’s needs', 'Closing the sale', 'Giving a discount', 'Ending the call'],
                ['Upselling means…', 'Offering a better or higher-value option', 'Refusing to sell', 'Selling below cost', 'Hiding prices'],
                ['Handling an objection well means…', 'Listening, clarifying and answering the concern', 'Arguing with the customer', 'Ignoring it', 'Raising the price'],
            ],
            'Digital marketing' => [
                ['A call to action (CTA) tells the audience…', 'What to do next, such as “Order now”', 'The company’s history', 'The tax rate', 'The owner’s address'],
                ['Targeting in online ads means…', 'Showing ads to a chosen audience by location, age or interest', 'Showing ads to everyone at random', 'Printing flyers', 'Removing all ads'],
                ['A conversion is…', 'A visitor completing a desired action, such as buying', 'Changing a logo', 'Converting currency', 'A website crash'],
            ],
            'Business planning' => [
                ['A SWOT analysis looks at…', 'Strengths, weaknesses, opportunities and threats', 'Sales, wages, orders and taxes', 'Suppliers, warehouses, owners and trucks', 'Stocks, wealth, outputs and tools'],
                ['The break-even point is reached when…', 'Total revenue equals total costs', 'Sales double', 'Costs are zero', 'Profit is highest'],
            ],
            'Inventory management' => [
                ['Why count inventory regularly?', 'To match records with stock and detect losses', 'To decorate the shelves', 'It isn’t useful', 'To raise prices'],
                ['A reorder point is…', 'The stock level at which new stock should be ordered', 'The store’s opening time', 'The return policy', 'The price tag'],
            ],
            'Customer relations' => [
                ['Repeat customers are encouraged most by…', 'Consistent quality and good service', 'Rude replies', 'Prices that change daily', 'Ignored complaints'],
                ['Collecting customer feedback helps a business…', 'Improve its products and service', 'Avoid customers', 'Hide problems', 'Reduce sales'],
            ],
        ],

        'drrm' => [
            'Hazard mapping' => [
                ['A hazard map shows…', 'Areas exposed to hazards such as floods or landslides', 'Only tourist spots', 'Bus schedules', 'Store locations'],
                ['Which data helps map flood-prone areas?', 'Elevation, rainfall and river records', 'Shoe sizes', 'Phone numbers', 'Favourite colours'],
                ['Ground validation of a hazard map means…', 'Checking the map against conditions on site', 'Printing it larger', 'Changing its colours', 'Sharing it online'],
            ],
            'Risk assessment' => [
                ['Disaster risk is commonly described as a function of…', 'Hazard, exposure and vulnerability', 'Rainfall and temperature only', 'Population and income only', 'Roads and bridges only'],
                ['Vulnerability refers to…', 'How susceptible people or assets are to harm', 'The size of the hazard', 'The weather forecast', 'The number of roads'],
                ['Which is a structural mitigation measure?', 'Building a flood control dike', 'A training seminar', 'An evacuation drill', 'A public announcement'],
            ],
            'Emergency response' => [
                ['In the Incident Command System, the incident commander…', 'Has overall responsibility for managing the incident', 'Only cooks for responders', 'Only drives the ambulance', 'Writes the news'],
                ['During evacuation, priority usually goes to…', 'Vulnerable groups such as children, older persons and PWDs', 'Those with the most luggage', 'Vehicles', 'Pets'],
                ['A rapid damage and needs assessment is done…', 'Soon after a disaster, to guide relief', 'Years later', 'Before any hazard exists', 'Only for insurance'],
            ],
            'First aid' => [
                ['For severe bleeding, the first action is to…', 'Apply direct pressure on the wound', 'Give the person water', 'Raise the head only', 'Wait for it to stop'],
                ['When you find an unconscious person, first…', 'Make sure the scene is safe, then check responsiveness', 'Move them immediately', 'Give them food', 'Leave to find a doctor'],
            ],
            'Community preparedness' => [
                ['A family preparedness plan should include…', 'Meeting places, contact numbers and a go-bag', 'Only a photo album', 'Party plans', 'A shopping list'],
                ['Community drills help residents…', 'Practise what to do in an emergency', 'Avoid learning the routes', 'Ignore warnings', 'Close all exits'],
            ],
            'Early warning systems' => [
                ['An effective early warning system needs…', 'Monitoring, warning dissemination and the community’s capacity to respond', 'Only a siren', 'Only social media', 'Only a website'],
                ['A PAGASA red rainfall warning means…', 'Serious flooding is expected and evacuation may be needed', 'Light rain only', 'Sunny weather', 'No action is needed'],
            ],
        ],

        'social_work' => [
            'Case management' => [
                ['Case management begins with…', 'Intake and assessment of the client’s situation', 'Closing the case', 'Billing the client', 'Publishing the story'],
                ['A case plan should be…', 'Developed with the client, with clear goals', 'Written without the client', 'Kept secret from the client', 'The same for every client'],
                ['A referral means…', 'Connecting the client to another service that can help', 'Ending all help', 'Charging a fee', 'Posting online'],
            ],
            'Interviewing & counseling' => [
                ['Active listening includes…', 'Paraphrasing and reflecting the client’s feelings', 'Interrupting with advice', 'Checking your phone', 'Changing the topic'],
                ['Confidentiality means a social worker…', 'Protects client information unless law or safety requires disclosure', 'Shares stories freely', 'Posts cases online', 'Tells the client’s neighbours'],
                ['Open-ended questions…', 'Invite the client to explain in their own words', 'Can only be answered yes or no', 'Should always be avoided', 'Are for strangers only'],
            ],
            'Community organizing' => [
                ['Community organizing usually starts with…', 'Integration: getting to know the community', 'Holding elections', 'Building a hall', 'Asking for donations'],
                ['A participatory approach means…', 'Community members take part in decisions', 'Experts decide alone', 'Only officials speak', 'Outsiders run everything'],
                ['A community needs assessment identifies…', 'The community’s problems, resources and priorities', 'Only tourist sites', 'The worker’s salary', 'The weather'],
            ],
            'Social welfare laws' => [
                ['RA 7610 protects…', 'Children against abuse, exploitation and discrimination', 'Fisherfolk licenses', 'Road traffic', 'Tax collection'],
                ['RA 9262 addresses…', 'Violence against women and their children', 'Mining permits', 'School uniforms', 'Telecommunications'],
            ],
            'Documentation & reporting' => [
                ['A process recording documents…', 'The worker–client interaction, for learning and supervision', 'The office electricity use', 'The supply inventory', 'The weather'],
                ['Case notes should be…', 'Factual, timely and objective', 'Full of personal opinions', 'Written months later', 'Kept on loose paper'],
            ],
            'Group work' => [
                ['In group work, the facilitator should…', 'Make sure every member can take part', 'Do all the talking', 'Favour one member', 'Avoid setting goals'],
                ['Group norms are…', 'Agreed rules for how members behave in the group', 'The members’ ages', 'The size of the room', 'The snacks served'],
            ],
        ],

        'public_admin' => [
            'Records management' => [
                ['A records retention schedule states…', 'How long each type of record is kept and when it is disposed of', 'Staff birthdays', 'Office paint colours', 'Holiday dates'],
                ['Why classify and index records?', 'So they can be found quickly when needed', 'To make them heavier', 'To hide them', 'It isn’t useful'],
                ['Personal data in government records must be handled under…', 'The Data Privacy Act of 2012 (RA 10173)', 'The Fisheries Code', 'The Clean Water Act', 'The Tariff Code'],
            ],
            'Public service delivery' => [
                ['The Ease of Doing Business Act (RA 11032) requires agencies to…', 'Set clear processing times and publish a Citizen’s Charter', 'Raise all fees', 'Close on weekdays', 'Remove all forms'],
                ['A Citizen’s Charter tells the public…', 'The steps, requirements, fees and time for each service', 'Employees’ salaries', 'Office gossip', 'Holiday parties'],
                ['Good public service is…', 'Courteous, timely and transparent', 'Slow and secretive', 'Only for friends', 'Paid through bribes'],
            ],
            'Policy writing' => [
                ['A policy brief should open with…', 'The key issue and the recommendation', 'A long history', 'The author’s biography', 'The references'],
                ['Evidence-based policy means…', 'Decisions are grounded in data and research', 'Decisions by guesswork', 'Copying any law', 'Following rumours'],
                ['A policy options analysis compares…', 'Alternatives by criteria such as cost, impact and feasibility', 'Font styles', 'Office locations', 'Staff hobbies'],
            ],
            'Budgeting & finance' => [
                ['A government budget is mainly…', 'A plan of expected revenues and expenditures', 'A list of employees', 'A map of offices', 'A calendar'],
                ['In government accounting, an obligation is…', 'A commitment to pay for goods or services', 'A holiday', 'A complaint', 'A meeting'],
            ],
            'Local governance' => [
                ['The Local Government Code of 1991 is…', 'RA 7160', 'RA 9003', 'RA 10173', 'RA 7610'],
                ['The Sangguniang Bayan is the municipality’s…', 'Legislative body', 'Police force', 'Health center', 'Tourism office'],
            ],
            'Office administration' => [
                ['A memorandum is used to…', 'Communicate instructions or information within an organization', 'Pay taxes', 'Sell products', 'Book flights'],
                ['Good meeting minutes record…', 'Decisions, action items and who is responsible', 'Every joke told', 'Only attendance', 'The weather'],
            ],
        ],

        'criminology' => [
            'Criminal law' => [
                ['The Revised Penal Code of the Philippines is…', 'Act No. 3815', 'RA 7160', 'RA 9003', 'RA 10173'],
                ['A felony is…', 'An act or omission punishable by law, done by deceit or fault', 'Only a bad thought', 'Any argument', 'A civil contract'],
                ['An alibi is a defense that…', 'The accused was elsewhere when the crime happened', 'Admits the crime', 'Blames the victim', 'Asks for bail'],
            ],
            'Crime scene investigation' => [
                ['The first priority on arriving at a crime scene is…', 'Safety, and aid to anyone injured', 'Collecting souvenirs', 'Talking to the media', 'Cleaning the area'],
                ['Chain of custody documents…', 'Everyone who handled the evidence, and when', 'The suspect’s hobbies', 'The officer’s salary', 'The weather'],
                ['A crime scene is secured by…', 'Cordoning it off and controlling entry', 'Inviting onlookers', 'Moving evidence to a car', 'Washing surfaces'],
            ],
            'Law enforcement procedures' => [
                ['A person under custodial investigation must be told of…', 'The right to remain silent and to counsel', 'The right to a free meal', 'The right to choose the officer', 'The right to leave at any time'],
                ['A warrantless arrest is allowed when…', 'A person is caught in the act of committing a crime', 'An officer dislikes them', 'They refuse to talk', 'It is a weekend'],
                ['Use of force by police must be…', 'Necessary and proportionate', 'Maximum at all times', 'Used as punishment', 'Left unrecorded'],
            ],
            'Forensic science' => [
                ['Fingerprints identify people because…', 'Their ridge patterns are unique to each person', 'They change every year', 'Everyone has the same pattern', 'They show blood type'],
                ['Ballistics examines…', 'Firearms, bullets and cartridge cases', 'Handwriting', 'Soil samples only', 'Phone records'],
            ],
            'Report writing' => [
                ['A police report should be…', 'Clear, factual, complete and in time order', 'Full of opinions', 'Written days later from memory', 'Short, with no details'],
                ['The 5Ws and 1H in a report are…', 'Who, what, when, where, why and how', 'Weapons, wounds, witnesses, warrants, wages and hours', 'Week, weather, wind, water, wave and heat', 'None of these'],
            ],
            'Correctional administration' => [
                ['The main goal of modern corrections is…', 'Rehabilitating offenders and reintegrating them into society', 'Punishment only', 'Crowding prisons', 'Isolation forever'],
                ['Probation lets an offender…', 'Serve the sentence in the community under supervision', 'Avoid all conditions', 'Leave the country', 'Skip court'],
            ],
        ],
    ];

    /**
     * Each demo partner: accepted program code → [skill name => importance (2 required, 1 preferred)],
     * plus 1–3 preferred traits (informational only).
     */
    public const PARTNERS = [
        'Davao Agri-Ventures Packing Plant' => [
            'programs' => [
                'BSFT' => ['Food safety & sanitation' => 2, 'Quality assurance' => 2, 'Food processing' => 1],
                'BSAF' => ['Crop production' => 2, 'Farm records' => 1],
                'BSENTREP' => ['Inventory management' => 1, 'Bookkeeping' => 1],
            ],
            'traits' => ['conscientiousness', 'agreeableness'],
        ],
        'Tagum City IT Solutions Hub' => [
            'programs' => [
                'BSIT' => ['Web development (PHP/Laravel)' => 2, 'Frontend (Vue/React)' => 2, 'Database & SQL' => 2, 'Graphic & UI design' => 1, 'Mobile development' => 1],
                'BSIS' => ['Database & SQL' => 2, 'Data analysis' => 2, 'Web development (PHP/Laravel)' => 1],
                'BACOMM' => ['Social media management' => 2, 'Graphic design' => 1],
            ],
            'traits' => ['openness', 'conscientiousness', 'extraversion'],
        ],
        'Northern Davao Water District' => [
            'programs' => [
                'BSIT' => ['Networking' => 2, 'Technical support' => 1, 'Database & SQL' => 1],
                'BSMB' => ['Water quality testing' => 2, 'Field sampling' => 1],
                'BPA' => ['Records management' => 2, 'Public service delivery' => 1],
            ],
            'traits' => ['conscientiousness'],
        ],
        'Provincial Planning & Development Office' => [
            'programs' => [
                'BSIT' => ['GIS & mapping' => 2, 'Data analysis' => 2, 'Technical writing' => 1],
                'BSDRM' => ['Hazard mapping' => 2, 'Risk assessment' => 2],
                'BPA' => ['Policy writing' => 2, 'Budgeting & finance' => 1],
                'BPASPA' => ['Policy writing' => 1, 'Records management' => 1],
            ],
            'traits' => ['conscientiousness', 'openness'],
        ],
        'Samal Island Resort & Hospitality Group' => [
            'programs' => [
                'BSTM' => ['Front office operations' => 2, 'Customer service' => 2, 'Food & beverage service' => 1, 'Event management' => 1],
                'BSENTREP' => ['Customer relations' => 1, 'Sales & selling' => 1],
            ],
            'traits' => ['extraversion', 'agreeableness'],
        ],
        'Mindanao Food Processing Corp.' => [
            'programs' => [
                'BSFT' => ['HACCP' => 2, 'Laboratory analysis' => 2, 'Quality assurance' => 1],
                'BSENTREPSPA' => ['Inventory management' => 1],
            ],
            'traits' => ['conscientiousness'],
        ],
        'Carmen Municipal Agriculture Office' => [
            'programs' => [
                'BSAF' => ['Crop production' => 2, 'Soil management' => 2, 'Farm records' => 1],
                'BSFAS' => ['Aquaculture practices' => 2, 'Fisheries data recording' => 1],
                'BPA' => ['Public service delivery' => 1],
            ],
            'traits' => ['agreeableness', 'conscientiousness'],
        ],
        'Sto. Tomas Cooperative Bank' => [
            'programs' => [
                'BSENTREP' => ['Bookkeeping' => 2, 'Customer relations' => 1],
                'BSIS' => ['Database & SQL' => 2, 'Cybersecurity basics' => 2],
                'BPASPA' => ['Office administration' => 1],
            ],
            'traits' => ['conscientiousness', 'emotional_stability'],
        ],
        'Davao City Digital Services Inc.' => [
            'programs' => [
                'BSIT' => ['Web development (PHP/Laravel)' => 2, 'Frontend (Vue/React)' => 2, 'Mobile development' => 2, 'Database & SQL' => 1, 'Cybersecurity basics' => 1],
                'BSIS' => ['Data analysis' => 2, 'Database & SQL' => 1],
                'BACOMM' => ['Social media management' => 2, 'Video production' => 1],
                'BSENTREP' => ['Digital marketing' => 2],
            ],
            'traits' => ['openness', 'extraversion'],
        ],
        'Southern Mindanao Medical Center' => [
            'programs' => [
                'BSIT' => ['Database & SQL' => 2, 'Technical support' => 2, 'Networking' => 1],
                'BSSW' => ['Case management' => 2, 'Interviewing & counseling' => 2],
            ],
            'traits' => ['agreeableness', 'emotional_stability', 'conscientiousness'],
        ],
        'Kapalong Agri-Tech Cooperative' => [
            'programs' => [
                'BSAF' => ['Agroforestry systems' => 2, 'Nursery management' => 1],
                'BSENTREPSPA' => ['Bookkeeping' => 2],
                'BTLED' => ['Technology & livelihood skills' => 2],
            ],
            'traits' => ['conscientiousness'],
        ],
        'Nabunturan Rural Development Office' => [
            'programs' => [
                'BSDRM' => ['Community preparedness' => 2, 'Early warning systems' => 1],
                'BSSW' => ['Community organizing' => 2],
                'BPA' => ['Local governance' => 2],
            ],
            'traits' => ['agreeableness', 'extraversion'],
        ],
        'Mati Coastal Resource Center' => [
            'programs' => [
                'BSMB' => ['Coastal resource management' => 2, 'Marine species identification' => 2, 'Field sampling' => 1],
                'BSFAS' => ['Fisheries data recording' => 2, 'Aquaculture practices' => 1],
            ],
            'traits' => ['openness', 'conscientiousness'],
        ],
        'Mabini Mining Community Relations Office' => [
            'programs' => [
                'BACOMM' => ['Public relations' => 2, 'News writing' => 1],
                'BSSW' => ['Community organizing' => 2, 'Group work' => 1],
                'BSDRM' => ['Risk assessment' => 1],
            ],
            'traits' => ['extraversion', 'agreeableness'],
        ],
        'B.E. Dujali LGU MIS Division' => [
            'programs' => [
                'BSIT' => ['Networking' => 2, 'Hardware troubleshooting' => 2, 'Technical support' => 2, 'Database & SQL' => 1],
                'BPA' => ['Records management' => 1, 'Office administration' => 1],
            ],
            'traits' => ['conscientiousness'],
        ],
        'Asuncion Integrated Farm School' => [
            'programs' => [
                'BSEDSCI' => ['Lesson planning' => 2, 'Science content knowledge' => 2],
                'BSEDENG' => ['Lesson planning' => 1, 'English language & literature' => 1],
                'BSEDMATH' => ['Mathematics content knowledge' => 2, 'Assessment of learning' => 1],
                'BTLED' => ['Technology & livelihood skills' => 2, 'Classroom management' => 1],
                'BPED' => ['Sports & fitness instruction' => 2, 'Classroom management' => 1],
            ],
            'traits' => ['agreeableness', 'extraversion'],
        ],
        'Digos Valley Food Corp.' => [
            'programs' => ['BSFT' => ['Food safety & sanitation' => 2, 'HACCP' => 1]],
            'traits' => ['conscientiousness'],
        ],
        'Malita Agro-Industrial Estate' => [
            'programs' => ['BSAF' => ['Crop production' => 2, 'Soil management' => 1]],
            'traits' => ['conscientiousness'],
        ],
        'Pantukan Coastal Enterprises' => [
            'programs' => [
                'BSFAS' => ['Aquaculture practices' => 2],
                'BSTM' => ['Customer service' => 1],
                'BSCRIM' => ['Report writing' => 1, 'Law enforcement procedures' => 1],
            ],
            'traits' => ['emotional_stability'],
        ],
    ];

    /**
     * @return array<string, list<array{0: string, 1: string, 2: string, 3: string, 4: string}>> skill name => questions
     */
    public static function forProgram(string $code): array
    {
        $bank = [];
        foreach (self::PROGRAMS[$code] ?? [] as $family) {
            $bank += self::FAMILIES[$family];
        }

        return $bank;
    }
}
