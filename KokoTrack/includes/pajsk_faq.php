<?php
/*
 * Ready-made PAJSK questions. They are answered INSTANTLY from this list (no AI call, no quota),
 * and the same text is given to the AI as its rulebook so free-typed questions get the same facts.
 *
 * Everything below comes from the rules already used in KokoTrack. Please read it once and
 * adjust the wording to match your school's PAJSK guideline. Use **bold** for emphasis.
 */
function pajskFaq(): array
{
    return [
        ['q' => 'What is PAJSK?',
         'a' => "PAJSK stands for Pentaksiran Aktiviti Jasmani, Sukan dan Kokurikulum. It is the school assessment of your physical, sports and co-curricular activities. In KokoTrack it covers four areas: **Club / Society**, **Uniformed Body**, **Sports / Games** and **Extra-Curricular**."],

        ['q' => 'How is my grade decided?',
         'a' => "Your grade comes from this year's score out of 100:\n- **A**: 80 - 100\n- **B**: 60 - 79.9\n- **C**: 40 - 59.9\n- **D**: 20 - 39.9\n- **E**: 0 - 19.9\n**TL** means not assessed."],

        ['q' => 'What are the six marks inside each domain?',
         'a' => "Club, Uniformed Body and Sports are each marked out of 110 from six parts:\n- Attendance: 40\n- Involvement: 20\n- Achievement: 20\n- Position: 10\n- Commitment: 10\n- Service contribution: 10\nThe 110 is then converted to a score out of 100."],

        ['q' => 'How are my attendance marks worked out?',
         'a' => "Each domain has 12 meetings a year, and attending all 12 gives the full 40 marks. Your advisor teacher records every meeting, and only meetings marked Present count. The marks follow the official PAJSK attendance table, so they are not a straight line. For example, 7 meetings give 23.21 marks, not 23."],

        ['q' => 'Which domains count towards my total?',
         'a' => "The total score uses the average of your **best two** domains (out of 100) together with your Extra-Curricular mark (out of 10). Your weakest main domain only matters if it rises into your best two."],

        ['q' => "What is the difference between this year's score and CGPA?",
         'a' => "This year's score decides your grade. CGPA is the cumulative score over the years you have results for. The merit shown on your dashboard is 10% of your CGPA, out of 10."],

        ['q' => 'Who records my attendance?',
         'a' => "Your advisor teacher records attendance for every meeting. You cannot submit or change it yourself, so if a meeting looks wrong, speak to your advisor teacher."],

        ['q' => 'Why does my dashboard say there are no results yet?',
         'a' => "Scores appear after your teacher verifies your co-curricular records. The result is updated once your Club, Uniformed Body and Sports registrations are all approved."],

        ['q' => 'What does Pending mean?',
         'a' => "Pending means a record you submitted is waiting for your teacher to review. It does not count towards your marks until it is approved."],

        ['q' => 'How can I earn more marks?',
         'a' => "Three parts are in your hands:\n- Attend every meeting.\n- Submit the events and activities you take part in. Events at higher levels (school, district/zone, division, state, national, international) are usually worth more.\n- Submit certificates when you win or place in competitions.\nPosition, Commitment and Service contribution are marked by your advisor teacher, so they are not something you can work on. They are shown in grey on your dashboard."],

        ['q' => 'How do I register or change my activity?',
         'a' => "Register on the Registration page. To change your activity or position later, ask your advisor teacher, who can reassign it."],
    ];
}

/** The same facts as plain text, for the AI's instructions. */
function pajskFaqForPrompt(): string
{
    $lines = ["PAJSK RULES (the only rules you may rely on):"];
    foreach (pajskFaq() as $item) {
        $lines[] = "Q: " . $item['q'];
        $lines[] = "A: " . str_replace('**', '', str_replace("\n", ' ', $item['a']));
    }
    return implode("\n", $lines);
}