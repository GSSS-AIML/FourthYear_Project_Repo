"""
RegistrationExcelExporter
─────────────────────────
Fills a company-supplied Excel template (or builds a default one) with student
data from the DB.

Column aliases map every likely Excel header variant to the exact Python
attribute name on the Student model. Special tokens:
  __serial__   → row number (1, 2, 3…)
  __first_name__ → Student.first_name if populated, else first word of Student.name
  __last_name__  → Student.last_name  if populated, else last word  of Student.name
  __middle_name__ → Student.middle_name if populated, else ""
  __full_name__   → Student.full_name   if populated, else Student.name
  __cgpa_pct__   → Student.cgpa × 10  (converts 0-10 CGPA to 0-100 %)

All keys in FIELD_ALIASES are lower-cased and space-normalised.
"""

from io import BytesIO
from decimal import Decimal

from openpyxl import Workbook, load_workbook


class RegistrationExcelExporter:
    """Preserves a company workbook's headers and fills student fields from DB."""

    # ── Alias map ─────────────────────────────────────────────────────────────
    # Key   = normalised Excel header  (lower-case, single-space)
    # Value = Student model attribute name, or a special token, or None (blank)
    #
    # DB column  → Python attribute mapping (from models.py / student.sql):
    #   id            → id
    #   usn           → usn
    #   name          → name
    #   FirstName     → first_name
    #   MiddleName    → middle_name
    #   LastName      → last_name
    #   FullName      → full_name
    #   DOB           → dob
    #   Gender        → gender
    #   BloodGroup    → blood_group
    #   mobile        → mobile
    #   email         → email
    #   Adhaar        → adhaar
    #   DL            → dl
    #   Passport      → passport
    #   Nationality   → nationality
    #   Domicile      → domicile
    #   MotherTongue  → mother_tongue
    #   Religion      → religion
    #   Caste         → caste
    #   CountryofBirth → country_of_birth
    #   StateofBirth   → state_of_birth
    #   CandidateId    → candidate_id
    #   FatherName     → father_name
    #   FatherOccupation → father_occupation
    #   FatherMobile   → father_mobile
    #   FatherEmailId  → father_email
    #   FatherIncome   → father_income
    #   MotherName     → mother_name
    #   MotherOccupation → mother_occupation
    #   MotherMobile   → mother_mobile
    #   MotherEmailId  → mother_email
    #   MotherIncome   → mother_income
    #   Degree         → degree
    #   dept           → dept
    #   ModeofAdmission → mode_of_admission
    #   AdmissionCategory → admission_category
    #   AcademicYear   → academic_year
    #   JoiningAcademicYear → joining_academic_year
    #   batch          → batch
    #   10thp          → tenth_percentage
    #   12thPercentage → twelfth_percentage
    #   dipper         → diploma_percentage
    #   City           → city
    #   State          → state
    #   Country        → country
    #   PermanentAddress → permanent_address
    #   College        → college
    #   backlogs       → backlogs
    #   RESUME         → resume
    #   LinkedInlink   → linkedin
    #   SGPA1-8        → sgpa1-sgpa8
    #   CGPA           → cgpa
    # ─────────────────────────────────────────────────────────────────────────

    FIELD_ALIASES: dict[str, str | None] = {

        # ── Serial ────────────────────────────────────────────────────────────
        "sl.no.": "__serial__", "sl no": "__serial__",
        "s.no": "__serial__",   "s.no.": "__serial__",
        "serial no": "__serial__", "serial number": "__serial__",
        "sr no": "__serial__",  "sr.no.": "__serial__",
        "#": "__serial__",

        # ── Full name ─────────────────────────────────────────────────────────
        "name": "name",
        "student name": "name",
        "candidate name": "name",
        "applicant name": "name",
        "full name": "__full_name__",
        "fullname": "__full_name__",

        # ── Split name (DB has FirstName / MiddleName / LastName columns) ─────
        "first name": "__first_name__",
        "firstname": "__first_name__",
        "first": "__first_name__",
        "middle name": "__middle_name__",
        "middlename": "__middle_name__",
        "last name": "__last_name__",
        "lastname": "__last_name__",
        "surname": "__last_name__",

        # ── USN / ID ──────────────────────────────────────────────────────────
        "usn": "usn",
        "candidateid": "candidate_id",
        "candidate id": "candidate_id",
        "roll no": "usn",
        "roll number": "usn",
        "registration no": "usn",
        "enrollment no": "usn",
        "student id": "usn",

        # ── Contact ───────────────────────────────────────────────────────────
        "email": "email",
        "email id": "email",
        "emailid": "email",
        "email address": "email",
        "emailaddress": "email",
        "e-mail": "email",
        "e-mail id": "email",
        "mobile": "mobile",
        "mobile no": "mobile",
        "mobile no.": "mobile",
        "mobile number": "mobile",
        "phone": "mobile",
        "phone no": "mobile",
        "phone number": "mobile",
        "contact no": "mobile",
        "contact number": "mobile",

        # ── Personal ──────────────────────────────────────────────────────────
        "dob": "dob",
        "date of birth": "dob",
        "birth date": "dob",
        "gender": "gender",
        "sex": "gender",
        "blood group": "blood_group",
        "bloodgroup": "blood_group",
        "blood type": "blood_group",
        "adhaar": "adhaar",
        "aadhar": "adhaar",
        "aadhar no": "adhaar",
        "aadhar number": "adhaar",
        "aadhaar": "adhaar",
        "aadhaar number": "adhaar",
        "dl": "dl",
        "driving license": "dl",
        "passport": "passport",
        "passport no": "passport",
        "passport number": "passport",
        "nationality": "nationality",
        "domicile": "domicile",
        "mother tongue": "mother_tongue",
        "mothertongue": "mother_tongue",
        "religion": "religion",
        "caste": "caste",
        "category": "caste",
        "country of birth": "country_of_birth",
        "countryofbirth": "country_of_birth",
        "state of birth": "state_of_birth",
        "stateofbirth": "state_of_birth",

        # ── Family ────────────────────────────────────────────────────────────
        "father name": "father_name",
        "fathername": "father_name",
        "father's name": "father_name",
        "father occupation": "father_occupation",
        "fatheroccupation": "father_occupation",
        "father's occupation": "father_occupation",
        "father mobile": "father_mobile",
        "fathermobile": "father_mobile",
        "father contact": "father_mobile",
        "father email": "father_email",
        "fatheremailid": "father_email",
        "father email id": "father_email",
        "father income": "father_income",
        "fatherincome": "father_income",
        "mother name": "mother_name",
        "mothername": "mother_name",
        "mother's name": "mother_name",
        "mother occupation": "mother_occupation",
        "motheroccupation": "mother_occupation",
        "mother mobile": "mother_mobile",
        "mothermobile": "mother_mobile",
        "mother contact": "mother_mobile",
        "mother email": "mother_email",
        "motheremailid": "mother_email",
        "mother email id": "mother_email",
        "mother income": "mother_income",
        "motherincome": "mother_income",

        # ── Academic — Degree / Branch ────────────────────────────────────────
        "degree": "degree",
        "qualification": "degree",
        "course": "degree",
        "program": "degree",
        "programme": "degree",
        "branch": "dept",
        "department": "dept",
        "dept": "dept",
        "stream": "dept",
        "specialization": "dept",
        "specialisation": "dept",
        "discipline": "dept",

        # ── Academic — Admission ──────────────────────────────────────────────
        "mode of admission": "mode_of_admission",
        "modeofadmission": "mode_of_admission",
        "admission category": "admission_category",
        "admissioncategory": "admission_category",
        "academic year": "academic_year",
        "academicyear": "academic_year",
        "joining academic year": "joining_academic_year",
        "joiningacademicyear": "joining_academic_year",
        "joining year": "joining_academic_year",

        # ── Academic — Batch / Year ───────────────────────────────────────────
        "batch": "batch",
        "year of graduation": "batch",
        "graduation year": "batch",
        "passing year": "batch",
        "pass out year": "batch",
        "year of passing": "batch",
        "expected graduation": "batch",
        "year of passout": "batch",
        "passout year": "batch",

        # ── Academic — CGPA ───────────────────────────────────────────────────
        "cgpa": "cgpa",
        "be agg (cgpa)": "cgpa",
        "be cgpa": "cgpa",
        "be aggregate": "cgpa",
        "aggregate cgpa": "cgpa",
        "be agg": "cgpa",
        "ug cgpa": "cgpa",
        "overall cgpa": "cgpa",
        "cumulative gpa": "cgpa",
        "gpa": "cgpa",

        # ── Academic — CGPA as % (CGPA × 10) ─────────────────────────────────
        "graduation percentage": "__cgpa_pct__",
        "graduation %": "__cgpa_pct__",
        "be percentage": "__cgpa_pct__",
        "be %": "__cgpa_pct__",
        "ug percentage": "__cgpa_pct__",
        "ug %": "__cgpa_pct__",
        "overall percentage": "__cgpa_pct__",
        "aggregate percentage": "__cgpa_pct__",
        "aggregate %": "__cgpa_pct__",
        "b.e percentage": "__cgpa_pct__",
        "b.e %": "__cgpa_pct__",
        "degree percentage": "__cgpa_pct__",
        "degree %": "__cgpa_pct__",

        # ── Academic — 10th (DB: 10thp) ───────────────────────────────────────
        "10thp": "tenth_percentage",
        "10th %": "tenth_percentage",
        "10th%": "tenth_percentage",
        "10th percentage": "tenth_percentage",
        "10th /sslc %": "tenth_percentage",
        "10th marks": "tenth_percentage",
        "sslc %": "tenth_percentage",
        "sslc percentage": "tenth_percentage",
        "sslc marks": "tenth_percentage",
        "class x %": "tenth_percentage",
        "class x percentage": "tenth_percentage",
        "x percentage": "tenth_percentage",
        "x %": "tenth_percentage",
        "10th standard %": "tenth_percentage",
        "hslc %": "tenth_percentage",
        "matric %": "tenth_percentage",

        # ── Academic — 12th (DB: 12thPercentage) ─────────────────────────────
        "12thpercentage": "twelfth_percentage",
        "12th %": "twelfth_percentage",
        "12th%": "twelfth_percentage",
        "12th percentage": "twelfth_percentage",
        "12th /puc %": "twelfth_percentage",
        "12th marks": "twelfth_percentage",
        "puc %": "twelfth_percentage",
        "puc percentage": "twelfth_percentage",
        "puc marks": "twelfth_percentage",
        "class xii %": "twelfth_percentage",
        "class xii percentage": "twelfth_percentage",
        "xii percentage": "twelfth_percentage",
        "xii %": "twelfth_percentage",
        "12th standard %": "twelfth_percentage",
        "inter %": "twelfth_percentage",
        "intermediate %": "twelfth_percentage",
        "hsc %": "twelfth_percentage",

        # ── Academic — Diploma (DB: dipper) ──────────────────────────────────
        "dipper": "diploma_percentage",
        "diploma %": "diploma_percentage",
        "diploma%": "diploma_percentage",
        "diploma percentage": "diploma_percentage",
        "diploma marks": "diploma_percentage",
        "polytechnic %": "diploma_percentage",

        # ── Academic — Backlogs ───────────────────────────────────────────────
        "backlogs": "backlogs",
        "backloghistory": "backlogs",
        "no of backlogs": "backlogs",
        "number of backlogs": "backlogs",
        "active backlogs": "backlogs",
        "standing arrears": "backlogs",
        "current backlogs": "backlogs",
        "arrears": "backlogs",

        # ── Academic — SGPA (DB: SGPA1..SGPA8) ───────────────────────────────
        "sgpa1": "sgpa1", "sgpa 1": "sgpa1", "sem 1 sgpa": "sgpa1", "semester 1": "sgpa1",
        "sgpa2": "sgpa2", "sgpa 2": "sgpa2", "sem 2 sgpa": "sgpa2", "semester 2": "sgpa2",
        "sgpa3": "sgpa3", "sgpa 3": "sgpa3", "sem 3 sgpa": "sgpa3", "semester 3": "sgpa3",
        "sgpa4": "sgpa4", "sgpa 4": "sgpa4", "sem 4 sgpa": "sgpa4", "semester 4": "sgpa4",
        "sgpa5": "sgpa5", "sgpa 5": "sgpa5", "sem 5 sgpa": "sgpa5", "semester 5": "sgpa5",
        "sgpa6": "sgpa6", "sgpa 6": "sgpa6", "sem 6 sgpa": "sgpa6", "semester 6": "sgpa6",
        "sgpa7": "sgpa7", "sgpa 7": "sgpa7", "sem 7 sgpa": "sgpa7", "semester 7": "sgpa7",
        "sgpa8": "sgpa8", "sgpa 8": "sgpa8", "sem 8 sgpa": "sgpa8", "semester 8": "sgpa8",

        # ── Resume / LinkedIn ─────────────────────────────────────────────────
        "resume": "resume",
        "resume link": "resume",
        "resume link ( pdf link should be strictly publicly accessible )": "resume",
        "resumelink": "resume",
        "cv link": "resume",
        "cv": "resume",
        "portfolio": "resume",
        "portfolio link": "resume",
        "resume url": "resume",
        "linkedin": "linkedin",
        "linkedinlink": "linkedin",
        "linkedin profile": "linkedin",
        "linkedin url": "linkedin",
        "linkedin link": "linkedin",

        # ── Address ───────────────────────────────────────────────────────────
        "city": "city",
        "state": "state",
        "country": "country",
        "permanent address": "permanent_address",
        "permanentaddress": "permanent_address",
        "address": "permanent_address",
        "current address": "permanent_address",

        # ── College ───────────────────────────────────────────────────────────
        "college": "college",
        "college name": "college",
        "institution": "college",
        "institute": "college",
        "university": "college",

        # ── DB columns that have no display mapping ───────────────────────────
        "file": None,
        "section": None,
        "hostel": None,
        "entrancename": None,
        "entrance name": None,
        "10thinstitution": None, "10th institution": None,
        "10thboard": None, "10th board": None,
        "10thyearofpassing": None, "10th year of passing": None,
        "12th institution": None, "xiinstitution": None, "xiiinstitution": None,
        "12thboard": None, "12th board": None,
        "12thyearofpassing": None, "12th year of passing": None,
        "diplomainstitution": None, "diploma institution": None,
        "diplomaboard": None, "diploma board": None,
        "diplomaspecialization": None, "diploma specialization": None,
        "diplomayearofpassing": None, "diploma year of passing": None,
        "12thp": None,   # text column — not numeric, use 12thPercentage instead
        "register": None,
    }

    # ─────────────────────────────────────────────────────────────────────────

    def build(
        self,
        students,
        template: bytes | None = None,
        filename: str = "eligible_students.xlsx",
    ) -> tuple[str, bytes]:
        workbook = load_workbook(BytesIO(template)) if template else Workbook()
        sheet = workbook.active
        headers = [cell.value for cell in sheet[1]]
        if not any(headers):
            # Default columns when no template
            headers = ["Name", "USN", "CGPA", "10th %", "12th %", "Resume Link"]
            for col, header in enumerate(headers, 1):
                sheet.cell(1, col, header)

        for index, student in enumerate(students, 1):
            row_num = index + 1   # row 2 onward (row 1 = headers)

            # ── Pre-compute derived / split fields ────────────────────────────

            # Use DB FirstName/LastName/MiddleName directly if populated,
            # otherwise derive from the name column
            db_first  = getattr(student, "first_name",  None) or ""
            db_middle = getattr(student, "middle_name", None) or ""
            db_last   = getattr(student, "last_name",   None) or ""
            db_full   = getattr(student, "full_name",   None) or ""

            full_name = getattr(student, "name", "") or ""
            name_parts = full_name.strip().split()

            if db_first:
                first_name  = db_first
                middle_name = db_middle
                last_name   = db_last
            elif len(name_parts) == 1:
                first_name  = name_parts[0]
                middle_name = ""
                last_name   = ""
            else:
                first_name  = name_parts[0]
                last_name   = name_parts[-1]
                middle_name = " ".join(name_parts[1:-1])

            resolved_full = db_full or full_name

            # CGPA → percentage (multiply by 10)
            raw_cgpa = getattr(student, "cgpa", None)
            cgpa_pct = float(Decimal(str(raw_cgpa)) * Decimal("10")) if raw_cgpa is not None else ""

            # ── Write each cell ───────────────────────────────────────────────
            for col_num, header in enumerate(headers, 1):
                norm = " ".join(str(header or "").split()).casefold()
                field = self.FIELD_ALIASES.get(norm)

                if field == "__serial__":
                    value = index
                elif field == "__first_name__":
                    value = first_name
                elif field == "__middle_name__":
                    value = middle_name
                elif field == "__last_name__":
                    value = last_name
                elif field == "__full_name__":
                    value = resolved_full
                elif field == "__cgpa_pct__":
                    value = cgpa_pct
                elif field:
                    value = getattr(student, field, "") or ""
                    # GSSSIETW is an all-women's college — default Gender to Female
                    if field == "gender" and not value:
                        value = "Female"
                else:
                    value = ""

                sheet.cell(row=row_num, column=col_num, value=value)

        output = BytesIO()
        workbook.save(output)
        return filename, output.getvalue()
