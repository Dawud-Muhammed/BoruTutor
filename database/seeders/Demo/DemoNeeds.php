<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

final class DemoNeeds
{
    // Audience, subject and grade (plans provide their own), heading, brief,
    // local lesson, ETB, pricing basis. The first six appear on the newest page.
    public const PUBLIC = [
        ['self', 'Math', 'Ten', 'Grade 10 Mathematics', 'Please help with quadratic equations.', false, 400, 'hour'],
        ['linked', 'English', 'Nine', 'Grade 9 English', 'Help improve reading and writing through short stories.', true, 1200, 'week'],
        ['group', null, null, 'Grade 11 Physics', 'Our study group needs help with mechanics.', true, 600, 'hour'],
        ['linked', 'Chemistry', 'Nine', 'Grade 9 Chemistry', 'We need help balancing chemical equations.', true, 3500, 'month'],
        ['self', 'Biology', 'Eleven', 'Grade 11 Biology', 'I need a revision session on genetics.', false, 500, 'session'],
        ['family', null, null, 'Mixed-grade tutoring', 'We need a tutor for maths, physics and English.', false, 800, 'hour'],
        ['self', 'Math', 'Ten', 'Geometry practice', 'Help me explain each step in a proof.', false, 450, 'hour'],
        ['linked', 'English', 'Eleven', 'Essay writing', 'We want to improve essay structure and transitions.', false, 500, 'session'],
        ['self', 'Math', 'Ten', 'Graphing functions', 'I need to practise turning tables into graphs.', false, 350, 'hour'],
        ['linked', 'Biology', 'Ten', 'Cell division', 'Explain the stages of cell division with sketches.', true, 750, 'week'],
        ['self', 'Physics', 'Twelve', 'Electric circuits', 'I need feedback on my circuit diagrams.', false, 600, 'session'],
        ['linked', 'History', 'Eleven', 'Modern Ethiopian history', 'Help organise cause and effect in a timeline.', false, 2100, 'month'],
        ['self', 'Math', 'Ten', 'Exam preparation', 'I need practice with simultaneous equations.', false, 350, 'hour'],
        ['linked', 'Chemistry', 'Twelve', 'Reaction rates', 'Practise interpreting experimental data. የሙከራ ውጤቶችን ከሰንጠረዥ ወደ ግራፍ በመቀየር የኬሚካላዊ ለውጥ ፍጥነትን ማነጻጸር እፈልጋለሁ። የሙቀት መጠንና የትኩረት ለውጦች በውጤቱ ላይ የሚኖራቸውን ተጽዕኖ በምሳሌዎች እንወያይ።', false, 400, 'hour'],
        ['self', 'Physics', 'Eleven', 'Forces and motion', 'Help me understand free body diagrams.', true, 600, 'session'],
        ['linked', 'Math', 'Nine', 'Algebra foundations', 'Explain factorisation using examples.', false, 950, 'week'],
        ['self', 'English', 'Nine', 'Reading practice', 'I want to discuss a short story every week.', true, 520, 'hour'],
        ['family', null, null, 'Family revision plan', 'Three learners need practice in different subjects.', false, 300, 'week'],
        ['self', 'History', 'Twelve', 'Exam essay planning', 'Work through evidence for short written answers.', false, 900, 'week'],
        ['linked', 'Geography', 'Ten', 'Map reading', 'Practise scales and contour lines.', true, 1400, 'month'],
        ['self', 'Biology', 'Nine', 'Plant cells', 'Help me compare plant and animal cells.', true, 300, 'hour'],
        ['linked', 'English', 'Twelve', 'Grammar review', 'Help with verb agreement and punctuation.', false, 1500, 'month'],
        ['self', 'Chemistry', 'Ten', 'Chemical bonds', 'Work through ionic bonding examples.', false, 400, 'session'],
        ['linked', 'Math', 'Ten', 'Probability basics', 'Show how to draw probability trees.', false, 700, 'week'],
    ];
}
