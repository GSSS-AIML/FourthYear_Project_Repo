<?php
// Replaces build_column_map() in upload.php with accurate version
$f = __DIR__ . '/upload.php';
$c = file_get_contents($f);

$marker = 'function build_column_map(): array {';
$pos    = strrpos($c, $marker); // last occurrence
if ($pos === false) die("Marker not found\n");

// Everything before the function
$before = substr($c, 0, $pos);

// New function
$newFn = <<<'PHPFN'
// ── Normalise a header string for fuzzy matching ──────────────────────────────
// Removes special chars, collapses spaces, lowercases
function norm_header(string $h): string {
    $h = strtolower($h);
    // Remove content in parens like "(10th)" or "formula:- (cgpa)x10"
    $h = preg_replace('/\(.*?\)/', '', $h);
    // Keep only alphanumeric and spaces
    $h = preg_replace('/[^a-z0-9 ]/', ' ', $h);
    // Collapse whitespace
    $h = trim(preg_replace('/\s+/', ' ', $h));
    return $h;
}

// ── Map normalised header → exact DB column name ──────────────────────────────
// DB columns (exact): id,usn,name,FirstName,MiddleName,LastName,FullName,DOB,
// Gender,BloodGroup,mobile,email,Adhaar,PAN,enc_flag,DL,Passport,Nationality,
// Domicile,MotherTongue,Religion,Caste,CountryofBirth,StateofBirth,CandidateId,
// FatherName,FatherOccupation,FatherMobile,FatherEmailId,FatherIncome,
// MotherName,MotherOccupation,MotherMobile,MotherEmailId,MotherIncome,
// Degree,dept,ModeofAdmission,AdmissionCategory,AcademicYear,JoiningAcademicYear,
// batch,File,Section,Hostel,EntranceName,
// 10thInstitution,10thBoard,10thYearofPassing,10thp,
// XIInstitution,XIIInstitution,12thYearofPassing,12thp,12thPercentage,
// DIPLOMAInstitution,DIPLOMABoard,DIPLOMASpecialization,DIPLOMAYearofPassing,dipper,
// City,State,Country,PermanentAddress,College,BacklogHistory,backlogs,
// RESUME,LinkedInlink,SGPA1-8,CGPA,register,grup
function build_column_map(): array {
    // Keys are normalised (lowercase, no special chars, single spaces)
    // null = skip column (don't import)
    return [
        // ── Skip columns ──────────────────────────────────────────────────────
        'sl no'                              => null,
        'slno'                               => null,
        'sl'                                 => null,
        'sno'                                => null,
        'serial number'                      => null,
        'serial no'                          => null,
        'cgpa in percentage'                 => null,
        'cgpa x10'                           => null,
        'cgpa percentage'                    => null,
        'enc flag'                           => null,
        'register'                           => null,
        'grup'                               => null,
        'file'                               => null,
        'hostel'                             => null,
        'entrance name'                      => null,
        'candidateid'                        => 'CandidateId',

        // ── Core identity ─────────────────────────────────────────────────────
        'usn'                                => 'usn',
        'university serial number'           => 'usn',
        'university sl no'                   => 'usn',
        'name'                               => 'name',
        'full name'                          => 'name',
        'fullname'                           => 'name',
        'student name'                       => 'name',
        'first name'                         => 'FirstName',
        'firstname'                          => 'FirstName',
        'last name'                          => 'LastName',
        'lastname'                           => 'LastName',
        'middle name'                        => 'MiddleName',
        'middlename'                         => 'MiddleName',

        // ── Contact ───────────────────────────────────────────────────────────
        'email'                              => 'email',
        'email id'                           => 'email',
        'emailid'                            => 'email',
        'email address'                      => 'email',
        'mail'                               => 'email',
        'mail id'                            => 'email',
        'phone'                              => 'mobile',
        'phone number'                       => 'mobile',
        'phonenumber'                        => 'mobile',
        'mobile'                             => 'mobile',
        'mobile number'                      => 'mobile',
        'mobilenumber'                       => 'mobile',
        'contact number'                     => 'mobile',
        'contact'                            => 'mobile',
        'ph no'                              => 'mobile',
        'ph'                                 => 'mobile',
        'mob'                                => 'mobile',

        // ── Personal ──────────────────────────────────────────────────────────
        'date of birth'                      => 'DOB',
        'dob'                                => 'DOB',
        'birth date'                         => 'DOB',
        'birthday'                           => 'DOB',
        'gender'                             => 'Gender',
        'sex'                                => 'Gender',
        'blood group'                        => 'BloodGroup',
        'bloodgroup'                         => 'BloodGroup',
        'blood type'                         => 'BloodGroup',
        'nationality'                        => 'Nationality',
        'religion'                           => 'Religion',
        'caste'                              => 'Caste',
        'domicile'                           => 'Domicile',
        'mother tongue'                      => 'MotherTongue',
        'mothertongue'                       => 'MotherTongue',
        'country of birth'                   => 'CountryofBirth',
        'state of birth'                     => 'StateofBirth',

        // ── ID documents ─────────────────────────────────────────────────────
        'aadhar card number'                 => 'Adhaar',
        'aadhar number'                      => 'Adhaar',
        'adhaar'                             => 'Adhaar',
        'aadhaar'                            => 'Adhaar',
        'aadhar'                             => 'Adhaar',
        'adhar'                              => 'Adhaar',
        'aadhar no'                          => 'Adhaar',
        'pan card number'                    => 'PAN',
        'pan number'                         => 'PAN',
        'pan'                                => 'PAN',
        'pan no'                             => 'PAN',
        'dl'                                 => 'DL',
        'driving license'                    => 'DL',
        'driving licence'                    => 'DL',
        'dl number'                          => 'DL',
        'passport'                           => 'Passport',
        'passport number'                    => 'Passport',
        'passport no'                        => 'Passport',

        // ── Academic basics ───────────────────────────────────────────────────
        'branch'                             => 'dept',
        'department'                         => 'dept',
        'dept'                               => 'dept',
        'college'                            => 'College',
        'college name'                       => 'College',
        'degree'                             => 'Degree',
        'batch'                              => 'batch',
        'passing year'                       => 'batch',
        'graduation year'                    => 'batch',
        'section'                            => 'Section',
        'mode of admission'                  => 'ModeofAdmission',
        'admission category'                 => 'AdmissionCategory',
        'academic year'                      => 'AcademicYear',
        'joining academic year'              => 'JoiningAcademicYear',
        'joining year'                       => 'JoiningAcademicYear',

        // ── 10th ─────────────────────────────────────────────────────────────
        '10th sslc percentage'               => '10thp',
        '10th percentage'                    => '10thp',
        'sslc percentage'                    => '10thp',
        '10th marks'                         => '10thp',
        '10thp'                              => '10thp',
        '10th'                               => '10thp',
        '10th p'                             => '10thp',
        'year of passing 10th'               => '10thYearofPassing',
        '10th year of passing'               => '10thYearofPassing',
        '10th year'                          => '10thYearofPassing',
        '10th yop'                           => '10thYearofPassing',
        '10thyearofpassing'                  => '10thYearofPassing',
        '10th board'                         => '10thBoard',
        '10thboard'                          => '10thBoard',
        'sslc board'                         => '10thBoard',
        '10th institution'                   => '10thInstitution',
        '10thinstitution'                    => '10thInstitution',
        'sslc institution'                   => '10thInstitution',
        'sslc school'                        => '10thInstitution',

        // ── 12th / PUC ───────────────────────────────────────────────────────
        '12th 2nd puc percentage'            => '12thp',
        '12th percentage'                    => '12thp',
        'puc percentage'                     => '12thp',
        '2nd puc percentage'                 => '12thp',
        '12th marks'                         => '12thp',
        '12thp'                              => '12thp',
        '12th'                               => '12thp',
        '12th p'                             => '12thp',
        '12th percentage'                    => '12thPercentage',
        'year of passing 12th'               => '12thYearofPassing',
        '12th year of passing'               => '12thYearofPassing',
        '12th year'                          => '12thYearofPassing',
        '12th yop'                           => '12thYearofPassing',
        '12thyearofpassing'                  => '12thYearofPassing',
        '12th board'                         => null,       // ← no 12thBoard col in DB; skip
        '12thboard'                          => null,
        'puc board'                          => null,
        '12th institution'                   => 'XIIInstitution',
        'xiinstitution'                      => 'XIIInstitution',
        'puc institution'                    => 'XIIInstitution',
        '12th school'                        => 'XIIInstitution',
        'xi institution'                     => 'XIInstitution',
        'xiinstitution'                      => 'XIInstitution',

        // ── Diploma ───────────────────────────────────────────────────────────
        'diploma percentage'                 => 'dipper',
        'diploma p'                          => 'dipper',
        'dip percentage'                     => 'dipper',
        'dipper'                             => 'dipper',
        'diploma marks'                      => 'dipper',
        'year of passing dip'                => 'DIPLOMAYearofPassing',
        'diploma year of passing'            => 'DIPLOMAYearofPassing',
        'diploma year'                       => 'DIPLOMAYearofPassing',
        'dip year'                           => 'DIPLOMAYearofPassing',
        'diplomayearofpassing'               => 'DIPLOMAYearofPassing',
        'dip board'                          => 'DIPLOMABoard',
        'diploma board'                      => 'DIPLOMABoard',
        'diplomaboard'                       => 'DIPLOMABoard',
        'diploma institution'                => 'DIPLOMAInstitution',
        'diplomo institution'                => 'DIPLOMAInstitution',
        'diplomainstitution'                 => 'DIPLOMAInstitution',
        'diploma specialization'             => 'DIPLOMASpecialization',

        // ── SGPA ─────────────────────────────────────────────────────────────
        'sgpa of 1st semester'               => 'SGPA1',
        'sgpa of 2nd semester'               => 'SGPA2',
        'sgpa of 3rd semester'               => 'SGPA3',
        'sgpa of 4th semester'               => 'SGPA4',
        'sgpa of 5th semester'               => 'SGPA5',
        'sgpa of 6th semester'               => 'SGPA6',
        'sgpa of 7th semester'               => 'SGPA7',
        'sgpa of 8th semester'               => 'SGPA8',
        'sgpa 1st semester'                  => 'SGPA1',
        'sgpa 2nd semester'                  => 'SGPA2',
        'sgpa 3rd semester'                  => 'SGPA3',
        'sgpa 4th semester'                  => 'SGPA4',
        'sgpa 5th semester'                  => 'SGPA5',
        'sgpa 6th semester'                  => 'SGPA6',
        'sgpa 7th semester'                  => 'SGPA7',
        'sgpa 8th semester'                  => 'SGPA8',
        'sgpa 1'                             => 'SGPA1',
        'sgpa 2'                             => 'SGPA2',
        'sgpa 3'                             => 'SGPA3',
        'sgpa 4'                             => 'SGPA4',
        'sgpa 5'                             => 'SGPA5',
        'sgpa 6'                             => 'SGPA6',
        'sgpa 7'                             => 'SGPA7',
        'sgpa 8'                             => 'SGPA8',
        'sgpa1'                              => 'SGPA1',
        'sgpa2'                              => 'SGPA2',
        'sgpa3'                              => 'SGPA3',
        'sgpa4'                              => 'SGPA4',
        'sgpa5'                              => 'SGPA5',
        'sgpa6'                              => 'SGPA6',
        'sgpa7'                              => 'SGPA7',
        'sgpa8'                              => 'SGPA8',
        'sgpa sem 1'                         => 'SGPA1',
        'sgpa sem 2'                         => 'SGPA2',
        'sgpa sem 3'                         => 'SGPA3',
        'sgpa sem 4'                         => 'SGPA4',
        'sgpa sem 5'                         => 'SGPA5',
        'sgpa sem 6'                         => 'SGPA6',
        'sgpa sem 7'                         => 'SGPA7',
        'sgpa sem 8'                         => 'SGPA8',
        'cgpa upto current semester'         => 'CGPA',
        'cgpa'                               => 'CGPA',
        'cgpa current'                       => 'CGPA',

        // ── Backlogs ──────────────────────────────────────────────────────────
        'number of active backlogs'          => 'backlogs',
        'active backlogs'                    => 'backlogs',
        'backlogs'                           => 'backlogs',
        'no of backlogs'                     => 'backlogs',
        'no of active backlogs'              => 'backlogs',
        'backlog'                            => 'backlogs',
        'arrears'                            => 'backlogs',
        'backlog history'                    => 'BacklogHistory',
        'backloghistory'                     => 'BacklogHistory',

        // ── Resume & Links ────────────────────────────────────────────────────
        'resume'                             => 'RESUME',
        'resume link'                        => 'RESUME',
        'resume url'                         => 'RESUME',
        'linkedin link'                      => 'LinkedInlink',
        'linkedin'                           => 'LinkedInlink',
        'linkedin url'                       => 'LinkedInlink',
        'linkedin profile'                   => 'LinkedInlink',

        // ── Address ───────────────────────────────────────────────────────────
        'permanent address'                  => 'PermanentAddress',
        'address'                            => 'PermanentAddress',
        'city'                               => 'City',
        'state'                              => 'State',
        'country'                            => 'Country',

        // ── Parents ───────────────────────────────────────────────────────────
        'father name'                        => 'FatherName',
        'fathername'                         => 'FatherName',
        'father s name'                      => 'FatherName',
        'father occupation'                  => 'FatherOccupation',
        'father mobile'                      => 'FatherMobile',
        'father phone'                       => 'FatherMobile',
        'father contact'                     => 'FatherMobile',
        'father email'                       => 'FatherEmailId',
        'father email id'                    => 'FatherEmailId',
        'fatheremailid'                      => 'FatherEmailId',
        'father income'                      => 'FatherIncome',
        'mother name'                        => 'MotherName',
        'mothername'                         => 'MotherName',
        'mother s name'                      => 'MotherName',
        'mother occupation'                  => 'MotherOccupation',
        'mother mobile'                      => 'MotherMobile',
        'mother phone'                       => 'MotherMobile',
        'mother contact'                     => 'MotherMobile',
        'mother email'                       => 'MotherEmailId',
        'mother email id'                    => 'MotherEmailId',
        'motheremailid'                      => 'MotherEmailId',
        'mother income'                      => 'MotherIncome',
    ];
}

PHPFN;

// Find the old function and replace everything from it to end of file
$before = substr($c, 0, $pos - 100); // 100 chars before includes the comment block

// Find the comment block before the function
$commentStart = strrpos($before, '// ═══');
if ($commentStart !== false) $before = substr($c, 0, $commentStart);
else $before = substr($c, 0, $pos);

$newContent = $before . "\n" . $newFn;
file_put_contents($f, $newContent);
echo "Done\n";
echo shell_exec('c:\\xampp\\php\\php.exe -l ' . escapeshellarg($f));
